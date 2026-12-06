<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\ChecklistController;
use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\SettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Germina Co. REST API Routes (/api/*)
|--------------------------------------------------------------------------
|
| All routes below return JSON responses and are prefixed with `/api`
| automatically by Laravel's RouteServiceProvider.
| Authentication is intentionally omitted for this single-nursery MVP.
|
*/

// =========================================================================
// 1. MICROCLIMATE SENSOR TELEMETRY ROUTES
// Supports: ESP32-C3 hardware node / mock-sensor.js + Dashboard (index.html)
// =========================================================================
Route::post('/sensor-data', [SensorController::class, 'store']);
Route::get('/sensor-data/latest', [SensorController::class, 'latest']);
Route::get('/sensor-data/history', [SensorController::class, 'history']);

// =========================================================================
// 2. SEEDLING BATCH MANAGEMENT ROUTES
// Supports: Batches screen (batches.html) & Dashboard active batch widget
// =========================================================================
Route::apiResource('batches', BatchController::class)->only(['index', 'store', 'show']);

// =========================================================================
// 3. GROWING MEDIA PREPARATION CHECKLIST ROUTES
// Supports: Media Preparation screen (checklist.html) & offline sync queue
// =========================================================================
Route::post('/batches/{batchId}/checklist', [ChecklistController::class, 'update']);

// =========================================================================
// 4. ALERTS & TELEGRAM NOTIFICATION ROUTES
// Supports: Alerts & Settings screen (alerts.html)
// =========================================================================
Route::get('/alerts', [AlertController::class, 'index']);
Route::post('/alerts/{id}/acknowledge', [AlertController::class, 'acknowledge']);
Route::post('/test-alert', [AlertController::class, 'test']);

// =========================================================================
// 5. NURSERY THRESHOLDS & TELEGRAM CONFIGURATION ROUTES
// Supports: Alerts & Settings screen (alerts.html)
// =========================================================================
Route::get('/settings', [SettingController::class, 'index']);
Route::post('/settings/telegram', [SettingController::class, 'updateTelegram']);
Route::post('/settings/thresholds', [SettingController::class, 'updateThresholds']);