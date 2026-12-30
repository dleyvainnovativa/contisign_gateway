<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\HeartbeatRequest;
use App\Services\Agents\HeartbeatService;
use Illuminate\Http\JsonResponse;

class HeartbeatController extends Controller
{
    public function __construct(private readonly HeartbeatService $heartbeats) {}

    /** POST /api/v1/agent/heartbeat — report status, receive control flags. */
    public function store(HeartbeatRequest $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();

        return response()->json($this->heartbeats->record($agent, $request->validated()));
    }
}
