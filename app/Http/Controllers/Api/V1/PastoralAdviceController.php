<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddSoleAdvice;
use App\Actions\GetPastoralAdvices;
use App\Actions\ObserveCategory;
use App\Actions\UpdateAdvice;
use App\DTO\AdvicesDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePastoralAdviceRequest;
use App\Http\Resources\Api\V1\PastoralAdviceResource;
use App\Models\PastoralAdvices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PastoralAdviceController extends Controller
{
    /**
     * Advices grouped by theme (category, case-insensitive), 5 themes per page. `search` matches theme or advice text.
     */
    public function index(Request $request, GetPastoralAdvices $getPastoralAdvices): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:200']], ['search.max' => 'A busca pode ter no máximo 200 caracteres.']);

        $outcome = $getPastoralAdvices->handle($this->accessTokenId($request), $request->string('search')->toString());

        abort_unless($outcome->success && $outcome->data instanceof LengthAwarePaginator, 500, (string) $outcome->message);

        /** @var LengthAwarePaginator<int, array{category: string, advices: Collection<int, AdvicesDTO>}> $themes */
        $themes = $outcome->data;

        return response()->json([
            'data' => collect($themes->items())->map(fn (array $theme): array => [
                'category' => $theme['category'],
                'advices' => PastoralAdviceResource::collection($theme['advices'])->resolve($request),
            ])->values(),
            'meta' => [
                'current_page' => $themes->currentPage(),
                'last_page' => $themes->lastPage(),
                'total' => $themes->total(),
            ],
        ]);
    }

    public function store(SavePastoralAdviceRequest $request, AddSoleAdvice $addSoleAdvice): JsonResponse
    {
        $outcome = $addSoleAdvice->handle($request->string('category')->toString(), $request->string('advice')->toString(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof PastoralAdvices, 500, (string) $outcome->message);

        return (new PastoralAdviceResource($outcome->data))->additional(['message' => $outcome->message])->response()->setStatusCode(201);
    }

    public function update(SavePastoralAdviceRequest $request, int $pastoralAdvice, UpdateAdvice $updateAdvice): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $advice = PastoralAdvices::query()->where('access_token_id', $accessTokenId)->find($pastoralAdvice);

        abort_unless($advice instanceof PastoralAdvices, 404);

        $outcome = $updateAdvice->handle($pastoralAdvice, $request->string('category')->toString(), $request->string('advice')->toString(), $accessTokenId);

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return (new PastoralAdviceResource($advice->refresh()))->additional(['message' => $outcome->message])->response();
    }

    /**
     * Existing themes that start with `q` (case-insensitive), up to 5. Feeds the "Tema principal" suggestions.
     */
    public function categories(Request $request, ObserveCategory $observeCategory): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $outcome = $observeCategory->handle($this->accessTokenId($request), $request->string('q')->toString());

        return response()->json(['data' => $outcome->success ? $outcome->data : []]);
    }
}
