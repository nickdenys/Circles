<?php

use App\Http\Middleware\EnsureUserIsAllowlisted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', EnsureUserIsAllowlisted::class]);
