<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\StudentController;
use App\Http\Controllers\PayMongoController;
use App\Http\Middleware\RequireMobileApi;
use Illuminate\Support\Facades\Route;

/* Mobile API (docs/MOBILE_API.md). Read-only except sign-in/out; bearer tokens from Laravel Sanctum. */
Route::prefix('v1')->name('api.v1.')->middleware(RequireMobileApi::class)->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login');

    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::get('/announcements', [StudentController::class, 'announcements'])->name('announcements');
        Route::get('/students/{student}/schedule', [StudentController::class, 'schedule'])->name('schedule');
        Route::get('/students/{student}/grades', [StudentController::class, 'grades'])->name('grades');
        Route::get('/students/{student}/attendance', [StudentController::class, 'attendance'])->name('attendance');
        Route::get('/students/{student}/balance', [StudentController::class, 'balance'])->middleware('module:finance')->name('balance');
    });
});

/* PayMongo webhook: no session/CSRF; trust comes only from the HMAC signature. */
Route::post('/webhooks/paymongo', [PayMongoController::class, 'webhook'])->middleware('throttle:120,1')->name('paymongo.webhook');
