<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\CheckAccessTokenStillValid;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the data space (access_tokens row) of the logged-in user and stores its id
 * in the request attribute "access_token_id". The existing Actions keep receiving that id.
 */
final readonly class EnsureUserAccessToken
{
    public function __construct(private CheckAccessTokenStillValid $action) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $accessTokenId = $user instanceof User ? $user->access_token_id : null;

        if ($accessTokenId === null) {
            return response()->json(['message' => 'Sua conta ainda não está ligada a um espaço de dados. Fale com o administrador.'], Response::HTTP_FORBIDDEN);
        }

        if (! $this->action->handle($accessTokenId)->success) {
            return response()->json(['message' => 'O espaço de dados desta conta foi desativado. Fale com o administrador.'], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set('access_token_id', $accessTokenId);

        return $next($request);
    }
}
