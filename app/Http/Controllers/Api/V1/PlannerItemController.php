<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddPlannerItems;
use App\Actions\RemovePlannerItem;
use App\Actions\TogglePlannerItemRead;
use App\Http\Controllers\Controller;
use App\Models\Planner;
use App\Models\PlannerItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PlannerItemController extends Controller
{
    /**
     * Adds chapters ("c12") and works without chapters ("m7"), keys from GET /planners/{planner}/library.
     * Nothing new to add answers 422.
     */
    public function store(Request $request, int $planner, AddPlannerItems $addPlannerItems): JsonResponse
    {
        $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:500'],
            'keys.*' => ['string', 'regex:/^[mc]\d+$/'],
        ], [
            'keys.required' => 'Marque pelo menos um capítulo ou obra para adicionar.',
            'keys.min' => 'Marque pelo menos um capítulo ou obra para adicionar.',
            'keys.max' => 'Marque no máximo 500 itens de uma vez.',
            'keys.*' => 'Item inválido. Abra a lista de novo e marque outra vez.',
        ]);

        abort_unless(Planner::query()->where('access_token_id', $this->accessTokenId($request))->whereKey($planner)->exists(), 404);

        /** @var array<int, string> $keys */
        $keys = array_values(array_filter((array) $request->input('keys'), is_string(...)));
        $outcome = $addPlannerItems->handle($planner, $keys, $this->accessTokenId($request));

        return response()->json(['message' => $outcome->message], $outcome->success ? 201 : 422);
    }

    /**
     * Marks (`read: true`) or unmarks (`read: false`) the reading of an item.
     */
    public function update(Request $request, int $plannerItem, TogglePlannerItemRead $toggle): JsonResponse
    {
        $request->validate(['read' => ['required', 'boolean']], ['read.required' => 'Diga se o item foi lido (true) ou não (false).', 'read.boolean' => 'Use true ou false.']);

        $item = $this->owned($request, $plannerItem);

        if ($item->isRead() !== $request->boolean('read')) {
            $outcome = $toggle->handle($plannerItem, $this->accessTokenId($request));
            abort_unless($outcome->success, 500, (string) $outcome->message);
        }

        return response()->json(['data' => ['id' => $item->id, 'read_at' => $item->refresh()->read_at?->toIso8601String()]]);
    }

    /**
     * Takes the item out of the planner. The work and the chapter stay in the library.
     */
    public function destroy(Request $request, int $plannerItem, RemovePlannerItem $removePlannerItem): Response
    {
        $this->owned($request, $plannerItem);

        $outcome = $removePlannerItem->handle($plannerItem, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    private function owned(Request $request, int $plannerItem): PlannerItem
    {
        $accessTokenId = $this->accessTokenId($request);
        $item = PlannerItem::query()->whereHas('planner', fn ($query) => $query->where('access_token_id', $accessTokenId))->find($plannerItem);

        abort_unless($item instanceof PlannerItem, 404);

        return $item;
    }
}
