<?php

// No session and no CSRF here: callers send "Authorization: Bearer <token>".
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware(['workspace:token', 'throttle:api'])->group(__DIR__.'/app.php');
