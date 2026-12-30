<?php

use App\Http\Controllers\Api\V1\AgentEventController;
use App\Http\Controllers\Api\V1\ConfigurationController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\EnrollController;
use App\Http\Controllers\Api\V1\HeartbeatController;
use App\Http\Middleware\EnsureAgentActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Gateway agent API (v1)
|--------------------------------------------------------------------------
| Agents authenticate with a per-agent Sanctum token (ability: 'agent').
| Enrollment is the one unauthenticated endpoint — it's gated by a single-use
| code. The server always derives the client from the authenticated agent and
| never trusts a client id in the request.
*/

Route::prefix('v1')->group(function () {

    // Unauthenticated: exchange a one-time enrollment code for a token.
    Route::post('agent/enroll', [EnrollController::class, 'store']);

    // Authenticated agent endpoints.
    Route::middleware(['auth:sanctum', EnsureAgentActive::class])->group(function () {
        Route::get('agent/configuration', [ConfigurationController::class, 'show']);
        Route::post('agent/heartbeat', [HeartbeatController::class, 'store']);
        Route::post('agent/events', [AgentEventController::class, 'store']);

        Route::post('documents', [DocumentController::class, 'store']);
        Route::post('documents/status', [DocumentController::class, 'status']);
        Route::post('documents/acknowledge', [DocumentController::class, 'acknowledge']);
    });
});
