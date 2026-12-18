<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PostController;

Route::prefix('v1')->group(function () {
    Route::get('/ping', fn () => ['status' => 'ok']);

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/profiles/{profile:username}', [ProfileController::class, 'show']);

        Route::middleware('can:update,profile')->group(function () {
            Route::put('/profiles/{profile:username}', [ProfileController::class, 'update']);
            Route::post('/profiles/{profile:username}/avatar', [ProfileController::class, 'updateAvatar']);
            Route::delete('/profiles/{profile:username}/avatar', [ProfileController::class, 'destroyAvatar']);
        });

        Route::get('/posts', [PostController::class, 'index']);
        Route::post('/posts', [PostController::class, 'store'])->middleware('throttle:20,1');
        Route::get('/posts/{post}', [PostController::class, 'show']);
        Route::delete('/posts/{post}', [PostController::class, 'destroy'])->middleware('can:delete,post');

        Route::get('/profiles/{profile:username}/posts', [PostController::class, 'forProfile']);
    });
});