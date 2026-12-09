<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /**
     * Create a user. Requires the admin token (RIVER_ADMIN_TOKEN) as Bearer.
     */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        $user->access_token_id = $request->integer('access_token_id') ?: null;
        $user->save();

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}
