<?php

use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\McpTokenController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');

        Route::apiResource('tasks', TaskController::class);
        Route::post('tasks/{task}/accept', [TaskController::class, 'accept'])->name('tasks.accept');
        Route::patch('tasks/{task}/status', [TaskController::class, 'status'])->name('tasks.status');

        Route::get('tasks/{task}/comments', [CommentController::class, 'index'])->name('tasks.comments.index');
        Route::post('tasks/{task}/comments', [CommentController::class, 'store'])->name('tasks.comments.store');

        Route::post('tasks/{task}/attachments', [AttachmentController::class, 'store'])->name('tasks.attachments.store');
        Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
        Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

        Route::get('users', [DirectoryController::class, 'users'])->name('users.index');
        Route::get('teams', [DirectoryController::class, 'teams'])->name('teams.index');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');

        Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');

        Route::get('mcp-tokens', [McpTokenController::class, 'index'])->name('mcp-tokens.index');
        Route::post('mcp-tokens', [McpTokenController::class, 'store'])->middleware('throttle:10,1')->name('mcp-tokens.store');
        Route::delete('mcp-tokens/{tokenId}', [McpTokenController::class, 'destroy'])->whereNumber('tokenId')->name('mcp-tokens.destroy');
    });
});
