<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddReferenceMaterial;
use App\Actions\GetReferenceMaterials;
use App\DTO\ReferenceMaterialForm;
use App\Enums\ReferencesIcon;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReferenceMaterialRequest;
use App\Http\Resources\Api\V1\ReferenceMaterialResource;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReferenceMaterialController extends Controller
{
    /**
     * Library of the user, by title, 12 per page. Filters: `filter` (title or author), `type`, `group_id`.
     */
    public function index(Request $request, GetReferenceMaterials $getReferenceMaterials): JsonResponse
    {
        $request->validate([
            'filter' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', Rule::enum(ReferencesIcon::class)],
            'group_id' => ['nullable', 'integer'],
        ], [
            'filter.max' => 'O filtro pode ter no máximo 200 caracteres.',
            'type.enum' => 'Escolha um tipo da lista.',
            'group_id.integer' => 'Grupo inválido.',
        ]);

        $outcome = $getReferenceMaterials->handle(
            accessTokenId: $this->accessTokenId($request),
            filter: $request->string('filter')->toString(),
            type: $request->string('type')->toString(),
            groupId: $request->filled('group_id') ? $request->integer('group_id') : null,
        );

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return ReferenceMaterialResource::collection($outcome->data)->response();
    }

    public function store(StoreReferenceMaterialRequest $request, AddReferenceMaterial $addReferenceMaterial): JsonResponse
    {
        $outcome = $addReferenceMaterial->handle(ReferenceMaterialForm::attributesFrom($request->validated()), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof ReferenceMaterial, 500, (string) $outcome->message);

        return (new ReferenceMaterialResource($outcome->data->loadCount('citations')->load('groups')))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }
}
