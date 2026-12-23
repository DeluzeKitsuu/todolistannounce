<?php

namespace Pterodactyl\BlueprintFramework\Extensions\todolistannounce;

use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DiscordBotService
{
    private const API_BASE = 'https://discord.com/api/v10';

    public static function getSetting(string $key, ?string $default = null): ?string
    {
        $row = DB::table('todolist_settings')->where('key', $key)->first();
        return $row && $row->value !== '' ? $row->value : $default;
    }

    public static function setSetting(string $key, ?string $value): void
    {
        DB::table('todolist_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => Carbon::now(), 'created_at' => Carbon::now()]
        );
    }

    public static function getSecretSetting(string $key): ?string
    {
        $raw = self::getSetting($key);
        if ($raw === null || $raw === '') {
            return null;
        }

        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable $e) {
            // Fallback for legacy unencrypted values stored prior to v2.0.0
            return $raw;
        }
    }

    public static function setSecretSetting(string $key, ?string $value): void
    {
        if ($value === null || $value === '') {
            self::setSetting($key, null);
            return;
        }

        self::setSetting($key, Crypt::encryptString($value));
    }

    public static function isConfigured(): bool
    {
        return !empty(self::getSecretSetting('bot_token'))
            && !empty(self::getSetting('client_id'))
            && !empty(self::getSecretSetting('client_secret'));
    }

    private static function getPanelName(): string
    {
        return (string) config('app.name', 'Pterodactyl Panel');
    }

    /**
     * Send a Direct Message embed to a Discord User ID via the configured Bot Token.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function sendDirectMessage(string $discordUserId, array $embed): array
    {
        $botToken = self::getSecretSetting('bot_token');
        if (!$botToken) {
            return ['ok' => false, 'error' => 'Discord Bot Token is not configured by the administrator.'];
        }

        try {
            // 1. Open or retrieve DM channel with the user
            $dmResponse = Http::withHeaders([
                'Authorization' => 'Bot ' . $botToken,
                'Content-Type' => 'application/json',
            ])->post(self::API_BASE . '/users/@me/channels', [
                'recipient_id' => $discordUserId,
            ]);

            if (!$dmResponse->successful()) {
                $msg = $dmResponse->json('message') ?? 'Failed to open DM channel.';
                Log::warning('[TodolistAnnounce] Discord open DM failed: ' . $msg);
                return ['ok' => false, 'error' => $msg];
            }

            $channelId = $dmResponse->json('id');
            if (!$channelId) {
                return ['ok' => false, 'error' => 'Discord did not return a valid DM channel ID.'];
            }

            // 2. Send embed message to the DM channel
            $msgResponse = Http::withHeaders([
                'Authorization' => 'Bot ' . $botToken,
                'Content-Type' => 'application/json',
            ])->post(self::API_BASE . "/channels/{$channelId}/messages", [
                'embeds' => [$embed],
            ]);

            if (!$msgResponse->successful()) {
                $code = $msgResponse->json('code');
                $msg = $msgResponse->json('message') ?? 'Failed to send DM.';
                if ($code === 50007) {
                    $msg = 'Cannot send DM (Code 50007). Make sure you share a Discord server with the bot and allow DMs from server members.';
                }
                Log::warning('[TodolistAnnounce] Discord send DM failed: ' . $msg);
                return ['ok' => false, 'error' => $msg];
            }

            return ['ok' => true];
        } catch (\Throwable $e) {
            Log::error('[TodolistAnnounce] Discord API exception: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Unexpected error communicating with Discord API.'];
        }
    }

    /**
     * Send confirmation DM when a user creates a new To-Do item.
     */
    public static function notifyTaskCreated(int $userId, object $todo): void
    {
        $conn = DB::table('user_discord_connections')->where('user_id', $userId)->first();
        if (!$conn) {
            return;
        }

        $panelName = self::getPanelName();
        $fields = [
            [
                'name' => 'Priority',
                'value' => strtoupper($todo->priority),
                'inline' => true,
            ],
        ];

        if (!empty($todo->due_date)) {
            $due = Carbon::parse($todo->due_date);
            $fields[] = [
                'name' => 'Auto-Delete / Due Date',
                'value' => '<t:' . $due->timestamp . ':F> (<t:' . $due->timestamp . ':R>)',
                'inline' => true,
            ];
        } else {
            $fields[] = [
                'name' => 'Auto-Delete',
                'value' => 'No expiration set',
                'inline' => true,
            ];
        }

        self::sendDirectMessage($conn->discord_id, [
            'title' => 'New To-Do Created',
            'description' => "**{$todo->title}**",
            'color' => 0x06B6D4,
            'fields' => $fields,
            'footer' => ['text' => "{$panelName} • To-Do Notifications"],
            'timestamp' => Carbon::now()->toIso8601String(),
        ]);
    }

    /**
     * Check all tasks with a due_date:
     * - Send reminders at 3 days, 2 days, and 1 day before auto-deletion.
     * - Ignore tasks that still have >= 4 days remaining.
     * - Delete tasks once due_date has passed.
     *
     * @return array{reminded: int, deleted: int}
     */
    public static function processDueReminders(): array
    {
        $now = Carbon::now();
        $panelName = self::getPanelName();
        $remindedCount = 0;
        $deletedCount = 0;

        $todos = DB::table('user_todos')
            ->whereNotNull('due_date')
            ->get();

        foreach ($todos as $todo) {
            $due = Carbon::parse($todo->due_date);
            $secondsRemaining = $now->diffInSeconds($due, false);

            // 1. Task has expired -> notify user (if connected) & delete task
            if ($secondsRemaining <= 0) {
                $conn = DB::table('user_discord_connections')->where('user_id', $todo->user_id)->first();
                if ($conn) {
                    self::sendDirectMessage($conn->discord_id, [
                        'title' => 'To-Do Expired & Removed',
                        'description' => "Your to-do task **{$todo->title}** reached its deadline and has been automatically deleted from your dashboard.",
                        'color' => 0xEF4444,
                        'footer' => ['text' => "{$panelName} • Auto-Cleanup"],
                        'timestamp' => $now->toIso8601String(),
                    ]);
                }

                DB::table('user_todos')->where('id', $todo->id)->delete();
                $deletedCount++;
                continue;
            }

            // Calculate whole days remaining rounded up
            $daysRemaining = (int) ceil($secondsRemaining / 86400);

            // Do not send any reminder if 4 or more days remain
            if ($daysRemaining > 3) {
                continue;
            }

            $conn = DB::table('user_discord_connections')->where('user_id', $todo->user_id)->first();

            if ($daysRemaining === 3 && !$todo->reminded_3d) {
                if ($conn) {
                    self::sendDirectMessage($conn->discord_id, [
                        'title' => 'To-Do Expiration Reminder (3 Days Left)',
                        'description' => "Heads up! Your to-do task **{$todo->title}** will expire and be automatically deleted in **3 days**.",
                        'color' => 0xF59E0B,
                        'fields' => [
                            [
                                'name' => 'Scheduled Deletion',
                                'value' => '<t:' . $due->timestamp . ':F>',
                                'inline' => false,
                            ],
                        ],
                        'footer' => ['text' => "{$panelName} • To-Do Reminder"],
                        'timestamp' => $now->toIso8601String(),
                    ]);
                }
                DB::table('user_todos')->where('id', $todo->id)->update(['reminded_3d' => true]);
                $remindedCount++;
            } elseif ($daysRemaining === 2 && !$todo->reminded_2d) {
                if ($conn) {
                    self::sendDirectMessage($conn->discord_id, [
                        'title' => 'To-Do Expiration Reminder (2 Days Left)',
                        'description' => "Reminder: Your to-do task **{$todo->title}** will expire and be automatically deleted in **2 days**.",
                        'color' => 0xF97316,
                        'fields' => [
                            [
                                'name' => 'Scheduled Deletion',
                                'value' => '<t:' . $due->timestamp . ':F>',
                                'inline' => false,
                            ],
                        ],
                        'footer' => ['text' => "{$panelName} • To-Do Reminder"],
                        'timestamp' => $now->toIso8601String(),
                    ]);
                }
                DB::table('user_todos')->where('id', $todo->id)->update([
                    'reminded_3d' => true,
                    'reminded_2d' => true,
                ]);
                $remindedCount++;
            } elseif ($daysRemaining === 1 && !$todo->reminded_1d) {
                if ($conn) {
                    self::sendDirectMessage($conn->discord_id, [
                        'title' => 'Final Reminder: To-Do Expires in 1 Day',
                        'description' => "Final warning! Your to-do task **{$todo->title}** will expire and be automatically deleted in **less than 24 hours (1 day)**.",
                        'color' => 0xEF4444,
                        'fields' => [
                            [
                                'name' => 'Scheduled Deletion',
                                'value' => '<t:' . $due->timestamp . ':F> (<t:' . $due->timestamp . ':R>)',
                                'inline' => false,
                            ],
                        ],
                        'footer' => ['text' => "{$panelName} • Final Reminder"],
                        'timestamp' => $now->toIso8601String(),
                    ]);
                }
                DB::table('user_todos')->where('id', $todo->id)->update([
                    'reminded_3d' => true,
                    'reminded_2d' => true,
                    'reminded_1d' => true,
                ]);
                $remindedCount++;
            }
        }

        return [
            'reminded' => $remindedCount,
            'deleted' => $deletedCount,
        ];
    }
}