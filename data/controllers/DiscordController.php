<?php

namespace Pterodactyl\BlueprintFramework\Extensions\todolistannounce;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Http\Controllers\Controller;

class DiscordController extends Controller
{
    private function ensureAdmin(Request $request): void
    {
        if (!$request->user() || !$request->user()->root_admin) {
            abort(403, 'Access denied. Administrator privileges required.');
        }
    }

    /**
     * Get current user's Discord connection status + global bot availability.
     */
    public function status(Request $request): JsonResponse
    {
        $conn = DB::table('user_discord_connections')
            ->where('user_id', $request->user()->id)
            ->first();

        return response()->json([
            'data' => [
                'bot_configured' => DiscordBotService::isConfigured(),
                'invite_url' => DiscordBotService::getSetting('invite_url'),
                'connected' => (bool) $conn,
                'connection' => $conn ? [
                    'discord_id' => $conn->discord_id,
                    'discord_username' => $conn->discord_username,
                    'discord_avatar' => $conn->discord_avatar,
                    'connected_at' => $conn->created_at,
                ] : null,
            ],
        ]);
    }

    /**
     * Generate Discord OAuth2 authorization URL.
     */
    public function authUrl(Request $request): JsonResponse
    {
        if (!DiscordBotService::isConfigured()) {
            return response()->json([
                'error' => 'Discord integration is not configured yet by the administrator.',
            ], 400);
        }

        $clientId = DiscordBotService::getSetting('client_id');
        $redirectUri = rtrim(config('app.url'), '/') . '/';
        $state = bin2hex(random_bytes(20));

        Cache::put("todolist_discord_oauth:{$state}", $request->user()->id, Carbon::now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'identify',
            'state' => $state,
            'prompt' => 'consent',
        ]);

        return response()->json([
            'url' => 'https://discord.com/api/oauth2/authorize?' . $query,
        ]);
    }

    /**
     * Handle OAuth2 code exchange and link user's Discord account.
     */
    public function callback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $expectedUserId = Cache::pull("todolist_discord_oauth:{$validated['state']}");
        if (!$expectedUserId || (int) $expectedUserId !== (int) $request->user()->id) {
            return response()->json([
                'error' => 'Invalid or expired Discord OAuth2 state. Please try connecting again.',
            ], 400);
        }

        $clientId = DiscordBotService::getSetting('client_id');
        $clientSecret = DiscordBotService::getSecretSetting('client_secret');
        $redirectUri = rtrim(config('app.url'), '/') . '/';

        // 1. Exchange code for access token
        $tokenRes = Http::asForm()->post('https://discord.com/api/v10/oauth2/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $validated['code'],
            'redirect_uri' => $redirectUri,
        ]);

        if (!$tokenRes->successful() || !$tokenRes->json('access_token')) {
            return response()->json([
                'error' => 'Failed to verify authorization code with Discord. Check OAuth2 Redirect URI configuration.',
            ], 400);
        }

        // 2. Fetch Discord user identity
        $userRes = Http::withToken($tokenRes->json('access_token'))
            ->get('https://discord.com/api/v10/users/@me');

        if (!$userRes->successful() || !$userRes->json('id')) {
            return response()->json([
                'error' => 'Failed to retrieve your Discord profile information.',
            ], 400);
        }

        $discordUser = $userRes->json();
        $discordId = $discordUser['id'];
        $username = $discordUser['global_name'] ?? $discordUser['username'];
        $avatar = !empty($discordUser['avatar'])
            ? "https://cdn.discordapp.com/avatars/{$discordId}/{$discordUser['avatar']}.png"
            : null;

        $now = Carbon::now();
        DB::table('user_discord_connections')->updateOrInsert(
            ['user_id' => $request->user()->id],
            [
                'discord_id' => $discordId,
                'discord_username' => $username,
                'discord_avatar' => $avatar,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        // 3. Send immediate welcome DM via Bot
        $panelName = (string) config('app.name', 'Pterodactyl Panel');
        $dmResult = DiscordBotService::sendDirectMessage($discordId, [
            'title' => 'Discord Connected Successfully',
            'description' => "Hello **{$username}**! Your Discord account is now linked to your panel To-Do List.\n\nYou will receive instant DMs when you create new tasks and automatic reminders **3 days**, **2 days**, and **1 day** before any scheduled task expires.",
            'color' => 0x10B981,
            'footer' => ['text' => "{$panelName} • Discord Integration"],
            'timestamp' => $now->toIso8601String(),
        ]);

        return response()->json([
            'success' => true,
            'dm_sent' => $dmResult['ok'],
            'dm_warning' => $dmResult['ok'] ? null : ($dmResult['error'] ?? 'Could not send test DM.'),
        ]);
    }

    /**
     * Disconnect user's Discord account.
     */
    public function disconnect(Request $request): JsonResponse
    {
        DB::table('user_discord_connections')
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Send a test DM to the connected user.
     */
    public function testDm(Request $request): JsonResponse
    {
        $conn = DB::table('user_discord_connections')
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$conn) {
            return response()->json(['error' => 'Please connect your Discord account first.'], 400);
        }

        $panelName = (string) config('app.name', 'Pterodactyl Panel');
        $res = DiscordBotService::sendDirectMessage($conn->discord_id, [
            'title' => 'Test Notification',
            'description' => 'Your Discord DM connection is working properly!',
            'color' => 0x06B6D4,
            'footer' => ['text' => "{$panelName} • Connection Test"],
            'timestamp' => Carbon::now()->toIso8601String(),
        ]);

        if (!$res['ok']) {
            return response()->json(['error' => $res['error']], 400);
        }

        return response()->json(['success' => true]);
    }

    /**
     * [Admin Only] Retrieve masked Discord Bot & OAuth2 settings.
     */
    public function getAdminSettings(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $botToken = DiscordBotService::getSecretSetting('bot_token') ?? '';
        $clientSecret = DiscordBotService::getSecretSetting('client_secret') ?? '';

        return response()->json([
            'data' => [
                'client_id' => DiscordBotService::getSetting('client_id', ''),
                'has_bot_token' => $botToken !== '',
                'bot_token_hint' => $botToken !== '' ? '••••' . substr($botToken, -6) : '',
                'has_client_secret' => $clientSecret !== '',
                'client_secret_hint' => $clientSecret !== '' ? '••••' . substr($clientSecret, -4) : '',
                'invite_url' => DiscordBotService::getSetting('invite_url', ''),
                'redirect_uri' => rtrim(config('app.url'), '/') . '/',
            ],
        ]);
    }

    /**
     * [Admin Only] Save Discord Bot & OAuth2 settings.
     */
    public function saveAdminSettings(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'client_id' => ['nullable', 'string', 'max:64'],
            'bot_token' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'invite_url' => ['nullable', 'url', 'max:255'],
        ]);

        if (array_key_exists('client_id', $validated)) {
            DiscordBotService::setSetting('client_id', trim((string) $validated['client_id']));
        }
        if (!empty($validated['bot_token'])) {
            DiscordBotService::setSecretSetting('bot_token', trim($validated['bot_token']));
        }
        if (!empty($validated['client_secret'])) {
            DiscordBotService::setSecretSetting('client_secret', trim($validated['client_secret']));
        }
        if (array_key_exists('invite_url', $validated)) {
            DiscordBotService::setSetting('invite_url', trim((string) $validated['invite_url']));
        }

        return response()->json(['success' => true]);
    }

    /**
     * [Admin Only] Manually trigger the due-date reminder & auto-cleanup job.
     */
    public function runRemindersNow(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $stats = DiscordBotService::processDueReminders();
        return response()->json(['data' => $stats]);
    }
}