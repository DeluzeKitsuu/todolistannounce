<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\BlueprintFramework\Extensions\todolistannounce\TodoController;
use Pterodactyl\BlueprintFramework\Extensions\todolistannounce\AnnouncementController;
use Pterodactyl\BlueprintFramework\Extensions\todolistannounce\DiscordController;
use Pterodactyl\BlueprintFramework\Extensions\todolistannounce\DiscordBotService;

require_once __DIR__ . '/../private/services/DiscordBotService.php';
require_once __DIR__ . '/../private/controllers/TodoController.php';
require_once __DIR__ . '/../private/controllers/AnnouncementController.php';
require_once __DIR__ . '/../private/controllers/DiscordController.php';

// Register automatic reminder & auto-cleanup job into Pterodactyl's built-in Laravel Scheduler
// Runs automatically every 5 minutes via Pterodactyl's native `artisan schedule:run` cronjob
if (app()->runningInConsole()) {
    $schedule = app(Schedule::class);
    $schedule->call(function () {
        if (Schema::hasTable('user_todos')) {
            DiscordBotService::processDueReminders();
        }
    })
    ->everyFiveMinutes()
    ->name('todolistannounce:due-reminders')
    ->withoutOverlapping();
}

// Announcements
Route::prefix('/announcements')->group(function () {
    Route::get('/', [AnnouncementController::class, 'index']);
    Route::post('/', [AnnouncementController::class, 'store']);
    Route::put('/{id}', [AnnouncementController::class, 'update'])->whereNumber('id');
    Route::delete('/{id}', [AnnouncementController::class, 'destroy'])->whereNumber('id');
});

// Per-User To-Do List
Route::prefix('/todos')->group(function () {
    Route::get('/', [TodoController::class, 'index']);
    Route::post('/', [TodoController::class, 'store']);
    Route::patch('/{id}/toggle', [TodoController::class, 'toggle'])->whereNumber('id');
    Route::delete('/{id}', [TodoController::class, 'destroy'])->whereNumber('id');
});

// User Discord OAuth2 & DM Notifications
Route::prefix('/discord')->group(function () {
    Route::get('/status', [DiscordController::class, 'status']);
    Route::get('/auth-url', [DiscordController::class, 'authUrl']);
    Route::post('/callback', [DiscordController::class, 'callback']);
    Route::post('/test-dm', [DiscordController::class, 'testDm']);
    Route::delete('/disconnect', [DiscordController::class, 'disconnect']);
});

// Admin Discord Bot Settings
Route::prefix('/admin/discord')->group(function () {
    Route::get('/', [DiscordController::class, 'getAdminSettings']);
    Route::post('/', [DiscordController::class, 'saveAdminSettings']);
    Route::post('/run-reminders', [DiscordController::class, 'runRemindersNow']);
});