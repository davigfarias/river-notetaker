<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureAdminToken
{
    /**
     * Guards administrative endpoints with the static RIVER_ADMIN_TOKEN.
     * Without the value configured the endpoint is switched off (503), never open.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $adminToken = config('river.admin_token');

        if (! is_string($adminToken) || $adminToken === '') {
            return response()->json(['message' => 'Cadastro de usuários desligado. Configure RIVER_ADMIN_TOKEN no .env.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $sentToken = $request->bearerToken();

        if (! is_string($sentToken) || ! hash_equals($adminToken, $sentToken)) {
            return response()->json(['message' => 'Token de administrador ausente ou incorreto.'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
