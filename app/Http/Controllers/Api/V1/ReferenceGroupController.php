<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateReferenceGroup;
use App\Actions\DeleteReferenceGroup;
use App\Actions\ToggleReferenceGroupMaterial;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReferenceGroupRequest;
use App\Models\ReferenceGroup;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ReferenceGroupController extends Controller
{
    /**
     * Groups of the user, by name.
     */
    public function index(Request $request): JsonResponse
    {
        $groups = ReferenceGroup::query()->where('access_token_id', $this->accessTokenId($request))->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => $groups->map(fn (ReferenceGroup $group): array => ['id' => $group->id, 'name' => $group->name])->values()]);
    }

    /**
     * A name already used (ignoring case and accents) answers 422 on `name`.
     */
    public function store(StoreReferenceGroupRequest $request, CreateReferenceGroup $createReferenceGroup): JsonResponse
    {
        $outcome = $createReferenceGroup->handle($request->string('name')->toString(), $this->accessTokenId($request));

        if (! $outcome->success || ! $outcome->data instanceof ReferenceGroup) {
            throw ValidationException::withMessages(['name' => (string) $outcome->message]);
        }

        return response()->json(['data' => ['id' => $outcome->data->id, 'name' => $outcome->data->name], 'message' => $outcome->message], 201);
    }

    /**
     * Removes the group only: its works stay in the library.
     */
    public function destroy(Request $request, int $referenceGroup, DeleteReferenceGroup $deleteReferenceGroup): Response
    {
        $this->owned($request, $referenceGroup);

        $outcome = $deleteReferenceGroup->handle($referenceGroup, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    /**
     * Puts the work in the group. Calling it again changes nothing.
     */
    public function attach(Request $request, int $referenceGroup, int $referenceMaterial, ToggleReferenceGroupMaterial $toggle): Response
    {
        $this->toggleIfNeeded($request, $referenceGroup, $referenceMaterial, shouldBeIn: true, toggle: $toggle);

        return response()->noContent();
    }

    /**
     * Takes the work out of the group. Calling it again changes nothing.
     */
    public function detach(Request $request, int $referenceGroup, int $referenceMaterial, ToggleReferenceGroupMaterial $toggle): Response
    {
        $this->toggleIfNeeded($request, $referenceGroup, $referenceMaterial, shouldBeIn: false, toggle: $toggle);

        return response()->noContent();
    }

    private function toggleIfNeeded(Request $request, int $groupId, int $materialId, bool $shouldBeIn, ToggleReferenceGroupMaterial $toggle): void
    {
        $group = $this->owned($request, $groupId);

        abort_unless(ReferenceMaterial::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($materialId)->exists(), 404);

        if ($group->materials()->whereKey($materialId)->exists() === $shouldBeIn) {
            return;
        }

        $outcome = $toggle->handle($groupId, $materialId, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);
    }

    private function owned(Request $request, int $groupId): ReferenceGroup
    {
        $group = ReferenceGroup::query()->where('access_token_id', $this->accessTokenId($request))->find($groupId);

        abort_unless($group instanceof ReferenceGroup, 404);

        return $group;
    }
}
