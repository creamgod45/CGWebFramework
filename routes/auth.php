<?php

use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [\App\Http\Controllers\AuthController::class, 'login'])->name('login');
    Route::post('authenticate', [\App\Http\Controllers\AuthController::class, 'authenticate'])->name('authenticate');
    Route::get('register', [\App\Http\Controllers\AuthController::class, 'register'])->name('register');
    Route::post('register', [\App\Http\Controllers\AuthController::class, 'registered'])->name('registered');
});

Route::middleware('signed')->get('/email/verify', [\App\Http\Controllers\AuthController::class, 'verification'])->name('verification.verify');