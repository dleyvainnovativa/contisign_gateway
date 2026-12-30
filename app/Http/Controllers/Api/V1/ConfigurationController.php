<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Agents\AgentConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfigurationController extends Controller
{
    public function __construct(private readonly AgentConfigService $config) {}

    /** GET /api/v1/agent/configuration — full config (agent refreshes on version change). */
    public function show(Request $request): JsonResponse
    {
        /** @var \App\Models\Agent $agent */
        $agent = $request->user();

        return response()->json($this->config->forAgent($agent));
    }
}
