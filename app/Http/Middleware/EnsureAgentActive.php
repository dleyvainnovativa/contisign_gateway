<?php

namespace App\Http\Middleware;

use App\Models\Agent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/*
| Ensures the authenticated token belongs to an enabled Agent. Runs after
| auth:sanctum on all agent routes.
*/
class EnsureAgentActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $agent = $request->user();

        if (! $agent instanceof Agent) {
            return response()->json(['message' => 'Token de agente requerido.'], 403);
        }
        if (! $agent->enabled) {
            return response()->json(['message' => 'El agente está deshabilitado.'], 403);
        }

        return $next($request);
    }
}
