<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreatePrincipleTopic;
use App\Actions\GetPrincipleTopics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePrincipleTopicRequest;
use App\Http\Resources\Api\V1\PrincipleTopicResource;
use App\Models\PrincipleTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Principle topics are shared by every user (the table has no access_token_id), like in the Livewire app.
 */
class PrincipleTopicController extends Controller
{
    public function index(GetPrincipleTopics $getPrincipleTopics): JsonResponse
    {
        $outcome = $getPrincipleTopics->handle();

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return PrincipleTopicResource::collection($outcome->data)->response();
    }

    public function store(StorePrincipleTopicRequest $request, CreatePrincipleTopic $createPrincipleTopic): JsonResponse
    {
        $outcome = $createPrincipleTopic->handle($request->string('title')->toString());

        if (! $outcome->success || ! $outcome->data instanceof PrincipleTopic) {
            throw ValidationException::withMessages(['title' => (string) $outcome->message]);
        }

        return (new PrincipleTopicResource($outcome->data))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }
}
