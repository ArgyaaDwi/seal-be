<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LeavePermitController;
use App\Http\Controllers\Api\OAuthController;

Route::post('/login', [AuthController::class, 'login']);
Route::get('/auth/google/redirect', [OAuthController::class, 'redirect']);
Route::get('/auth/google/callback', [OAuthController::class, 'callback']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // employee
    Route::middleware('role:employee')->group(function () {
        Route::get('/my-leave-permits', [LeavePermitController::class, 'myLeaves']);
        Route::get('/my-leave-permits/{id}', [LeavePermitController::class, 'myLeaveDetail']);
        Route::post('/leave-permits', [LeavePermitController::class, 'store']);
    });

    // admin
    Route::middleware('role:admin')->group(function () {
        Route::get('/leave-permits', [LeavePermitController::class, 'index']);
        Route::get('/leave-permits/{id}', [LeavePermitController::class, 'show']);
        Route::patch('/leave-permits/{id}/status', [LeavePermitController::class, 'updateStatus']);
    });
});
