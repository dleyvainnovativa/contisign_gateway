<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/* Client portal access: a client user bound to a client_id. */
class EnsureClientUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->role !== UserRole::Client || ! $user->client_id) {
            abort(403, 'Acceso restringido a clientes.');
        }
        return $next($request);
    }
}
