<?php

use App\Http\Controllers\Api\ChangeLogController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\EmailController;
use App\Http\Controllers\Api\NotificationController;
use Illuminate\Support\Facades\Route;

// TODO: Add auth middleware (e.g., auth:sanctum) when authentication is configured.

Route::get('/notifications', [NotificationController::class, 'index']);
Route::get('/notifications/{notification}', [NotificationController::class, 'show']);
Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);

Route::get('/change-logs', [ChangeLogController::class, 'index']);
Route::get('/change-logs/{changeLog}', [ChangeLogController::class, 'show']);

Route::post('/emails/send', [EmailController::class, 'send']);

Route::post('/device-tokens', [DeviceTokenController::class, 'store']);
Route::delete('/device-tokens/{deviceToken}', [DeviceTokenController::class, 'destroy']);
