<?php

use App\Http\Controllers\Api\V1\PdfController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::prefix('users')->group(function () {
        Route::post('register', [UserController::class, 'register'])->middleware(['throttle:3,1', 'guest']);
        Route::post('login', [UserController::class, 'login'])->middleware(['throttle:5,1', 'guest']);

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('profile', [UserController::class, 'profile']);
            Route::post('logout', [UserController::class, 'logout']);
            Route::patch('update-profile', [UserController::class, 'updateProfile'])->middleware(['throttle:4,1']);
            Route::get('testUser', [UserController::class, 'testUser'])->middleware(['throttle:5,1']);
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('pdf/upload', [PdfController::class, 'upload']);
    });

});