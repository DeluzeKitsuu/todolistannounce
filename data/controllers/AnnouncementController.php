<?php

namespace Pterodactyl\BlueprintFramework\Extensions\todolistannounce;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;

class AnnouncementController extends Controller
{
    private function ensureAdmin(Request $request): void
    {
        if (!$request->user() || !$request->user()->root_admin) {
            abort(403, 'Access denied. This feature is restricted to administrators.');
        }
    }

    public function index(Request $request): JsonResponse
    {
        $isAdmin = (bool) ($request->user()?->root_admin ?? false);
        $query = DB::table('panel_announcements')
            ->leftJoin('users', 'panel_announcements.created_by', '=', 'users.id')
            ->select(
                'panel_announcements.*',
                'users.username as author_name'
            );

        // Non-admin users only see active and non-expired announcements
        if (!$isAdmin || !$request->boolean('all')) {
            $now = Carbon::now();
            $query->where('panel_announcements.is_active', true)
                ->where(function ($q) use ($now) {
                    $q->whereNull('panel_announcements.expires_at')
                      ->orWhere('panel_announcements.expires_at', '>', $now);
                });
        }

        $announcements = $query
            ->orderBy('panel_announcements.created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $announcements,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
            'severity' => ['required', 'in:info,warning,danger,success'],
            'is_active' => ['sometimes', 'boolean'],
            'is_dismissible' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $now = Carbon::now();
        $id = DB::table('panel_announcements')->insertGetId([
            'created_by' => $request->user()->id,
            'title' => trim($validated['title']),
            'message' => trim($validated['message']),
            'severity' => $validated['severity'],
            'is_active' => $validated['is_active'] ?? true,
            'is_dismissible' => $validated['is_dismissible'] ?? true,
            'expires_at' => !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at']) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $announcement = DB::table('panel_announcements')->where('id', $id)->first();

        return response()->json([
            'data' => $announcement,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $existing = DB::table('panel_announcements')->where('id', $id)->first();
        if (!$existing) {
            return response()->json(['error' => 'Announcement not found.'], 404);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
            'severity' => ['required', 'in:info,warning,danger,success'],
            'is_active' => ['sometimes', 'boolean'],
            'is_dismissible' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date'],
        ]);

        DB::table('panel_announcements')
            ->where('id', $id)
            ->update([
                'title' => trim($validated['title']),
                'message' => trim($validated['message']),
                'severity' => $validated['severity'],
                'is_active' => $validated['is_active'] ?? $existing->is_active,
                'is_dismissible' => $validated['is_dismissible'] ?? $existing->is_dismissible,
                'expires_at' => !empty($validated['expires_at']) ? Carbon::parse($validated['expires_at']) : null,
                'updated_at' => Carbon::now(),
            ]);

        $updated = DB::table('panel_announcements')->where('id', $id)->first();

        return response()->json([
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->ensureAdmin($request);

        $deleted = DB::table('panel_announcements')->where('id', $id)->delete();
        if (!$deleted) {
            return response()->json(['error' => 'Announcement not found.'], 404);
        }

        return response()->json(['success' => true]);
    }
}