<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\SettingsController as Settings;
use Illuminate\Support\Facades\Route;

Route::get('auth/state', [AuthController::class, 'state']);
Route::middleware('throttle:auth')->group(function () {
    Route::get('auth/invite/{token}', [AuthController::class, 'invite']);
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/forgot', [AuthController::class, 'forgot']);
    Route::post('auth/reset', [AuthController::class, 'reset']);
});
Route::post('auth/logout', [AuthController::class, 'logout']);

// Account actions that work even before the user belongs to an organization.
Route::middleware(['auth', 'throttle:api'])->prefix('app-api')->group(function () {
    Route::put('profile', [AuthController::class, 'profile']);
    Route::post('organizations', [AuthController::class, 'createOrganization']);
    Route::post('switch', [AuthController::class, 'switchOrganization']);
    Route::post('invitations/accept', [AuthController::class, 'accept']);
});

Route::prefix('app-api')->middleware(['workspace', 'throttle:api'])->group(function () {
    require __DIR__.'/app.php';
    // API tokens are only managed from a signed-in browser, never with another token.
    Route::get('tokens', [Settings::class, 'tokens']);
    Route::post('tokens', [Settings::class, 'createToken']);
    Route::delete('tokens/{id}', [Settings::class, 'destroyToken'])->whereNumber('id');
});

Route::get('reset-password/{token}', fn () => view('app'))->name('password.reset');
Route::view('/', 'app');
