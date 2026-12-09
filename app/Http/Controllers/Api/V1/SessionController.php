<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreSessionRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    /**
     * Log in with e-mail and password. Returns a Bearer token.
     *
     * @unauthenticated
     */
    public function store(StoreSessionRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->toString())->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'E-mail ou senha incorretos.',
            ]);
        }

        $expiresAt = now()->plus(days: config()->integer('river.session_token_days'));
        $newToken = $user->createToken($request->string('device_name', 'web')->toString(), ['*'], $expiresAt);

        return response()->json([
            'data' => [
                'token' => $newToken->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toIso8601String(),
                'user' => new UserResource($user),
            ],
        ], 201);
    }

    /**
     * The logged-in user and when the current token expires.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'expires_at' => $user->currentAccessToken()->expires_at?->toIso8601String(),
                'user' => new UserResource($user),
            ],
        ]);
    }

    /**
     * Log out: revokes the token used in this request.
     */
    public function destroy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()->delete();

        return response()->noContent();
    }
}
