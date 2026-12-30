<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EnrollRequest;
use App\Services\Agents\EnrollmentService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class EnrollController extends Controller
{
    public function __construct(private readonly EnrollmentService $enrollment) {}

    /** POST /api/v1/agent/enroll — exchange a one-time code for a token. */
    public function store(EnrollRequest $request): JsonResponse
    {
        try {
            $result = $this->enrollment->redeem(
                $request->string('code'),
                $request->only(['name', 'hostname', 'app_version']),
                $request->ip(),
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'agent_uuid' => $result['agent']->uuid,
            'token'      => $result['token'],
            'config'     => $result['config'],
        ], 201);
    }
}
