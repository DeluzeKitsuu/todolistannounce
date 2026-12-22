<?php

namespace Pterodactyl\BlueprintFramework\Extensions\todolistannounce;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;

class TodoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $todos = DB::table('user_todos')
            ->where('user_id', $request->user()->id)
            ->orderBy('is_completed', 'asc')
            ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $todos,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'priority' => ['nullable', 'in:low,medium,high'],
            'due_date' => ['nullable', 'date', 'after:now'],
        ]);

        $now = Carbon::now();
        $dueDate = !empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null;

        // Avoid duplicate DM on creation if the task starts at <= 3 days remaining
        $reminded3d = false;
        $reminded2d = false;
        $reminded1d = false;

        if ($dueDate) {
            $daysRemaining = (int) ceil($now->diffInSeconds($dueDate, false) / 86400);
            if ($daysRemaining <= 3) {
                $reminded3d = true;
            }
            if ($daysRemaining <= 2) {
                $reminded2d = true;
            }
            if ($daysRemaining <= 1) {
                $reminded1d = true;
            }
        }

        $id = DB::table('user_todos')->insertGetId([
            'user_id' => $request->user()->id,
            'title' => trim($validated['title']),
            'priority' => $validated['priority'] ?? 'medium',
            'is_completed' => false,
            'due_date' => $dueDate,
            'reminded_3d' => $reminded3d,
            'reminded_2d' => $reminded2d,
            'reminded_1d' => $reminded1d,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $todo = DB::table('user_todos')->where('id', $id)->first();

        // Immediately send Discord DM if user has linked Discord
        DiscordBotService::notifyTaskCreated($request->user()->id, $todo);

        return response()->json([
            'data' => $todo,
        ], 201);
    }

    public function toggle(Request $request, int $id): JsonResponse
    {
        $todo = DB::table('user_todos')
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (!$todo) {
            return response()->json(['error' => 'To-do item not found.'], 404);
        }

        $newState = !$todo->is_completed;
        DB::table('user_todos')
            ->where('id', $id)
            ->update([
                'is_completed' => $newState,
                'updated_at' => Carbon::now(),
            ]);

        $updated = DB::table('user_todos')->where('id', $id)->first();

        return response()->json([
            'data' => $updated,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $deleted = DB::table('user_todos')
            ->where('id', $id)
            ->where('user_id', $request->user()->id)
            ->delete();

        if (!$deleted) {
            return response()->json(['error' => 'To-do item not found.'], 404);
        }

        return response()->json(['success' => true]);
    }
}