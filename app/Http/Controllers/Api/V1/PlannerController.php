<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeletePlanner;
use App\Actions\GetPlanner;
use App\Actions\GetPlanners;
use App\Actions\SavePlanner;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePlannerRequest;
use App\Http\Resources\Api\V1\PlannerDetailResource;
use App\Http\Resources\Api\V1\PlannerResource;
use App\Models\Chapter;
use App\Models\Planner;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PlannerController extends Controller
{
    /**
     * Reading planners of the user, newest first, with reading progress.
     */
    public function index(Request $request, GetPlanners $getPlanners): JsonResponse
    {
        $outcome = $getPlanners->handle($this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return PlannerResource::collection($outcome->data)->response();
    }

    public function store(StorePlannerRequest $request, SavePlanner $savePlanner): JsonResponse
    {
        $outcome = $savePlanner->handle($request->plannerAttributes(), $this->accessTokenId($request));

        abort_unless($outcome->success && $outcome->data instanceof Planner, 500, (string) $outcome->message);

        return (new PlannerResource($outcome->data))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Planner with progress and its items in reading order.
     */
    public function show(Request $request, int $planner, GetPlanner $getPlanner): JsonResponse
    {
        return (new PlannerDetailResource($this->load($request, $planner, $getPlanner)))->response();
    }

    public function update(StorePlannerRequest $request, int $planner, SavePlanner $savePlanner, GetPlanner $getPlanner): JsonResponse
    {
        $this->load($request, $planner, $getPlanner);

        $outcome = $savePlanner->handle($request->plannerAttributes(), $this->accessTokenId($request), $planner);

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return (new PlannerDetailResource($this->load($request, $planner, $getPlanner)))
            ->additional(['message' => $outcome->message])
            ->response();
    }

    /**
     * Deletes the planner and its reading marks. Works and chapters stay in the library.
     */
    public function destroy(Request $request, int $planner, DeletePlanner $deletePlanner, GetPlanner $getPlanner): Response
    {
        $this->load($request, $planner, $getPlanner);

        $outcome = $deletePlanner->handle($planner, $this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    /**
     * Works of the library (with chapters) to pick from. Each option carries the key to send to POST /planners/{planner}/items
     * ("c{chapter}" or "m{work}" for a work without chapters) and whether it is already in the planner.
     */
    public function library(Request $request, int $planner, GetPlanner $getPlanner): JsonResponse
    {
        $request->validate(['search' => ['nullable', 'string', 'max:200']], ['search.max' => 'A busca pode ter no máximo 200 caracteres.']);

        $model = $this->load($request, $planner, $getPlanner);
        $taken = $model->items->map(fn ($item): string => $item->chapter_id !== null ? "c{$item->chapter_id}" : "m{$item->reference_material_id}")->all();
        $term = trim($request->string('search')->toString());

        $materials = ReferenceMaterial::query()
            ->where('access_token_id', $this->accessTokenId($request))
            ->with('chapters:id,reference_material_id,title,position')
            ->when($term !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', "%{$term}%")
                ->orWhere('author', 'like', "%{$term}%")))
            ->orderBy('title')
            ->get();

        return response()->json(['data' => $materials->map(fn (ReferenceMaterial $material): array => [
            'id' => $material->id,
            'title' => $material->title,
            'author' => $material->author,
            'options' => $material->chapters->isEmpty()
                ? [['key' => "m{$material->id}", 'title' => 'Obra inteira', 'in_planner' => in_array("m{$material->id}", $taken, true)]]
                : $material->chapters->map(fn (Chapter $chapter): array => [
                    'key' => "c{$chapter->id}",
                    'title' => $chapter->title,
                    'in_planner' => in_array("c{$chapter->id}", $taken, true),
                ])->values()->all(),
        ])->values()]);
    }

    private function load(Request $request, int $planner, GetPlanner $getPlanner): Planner
    {
        $outcome = $getPlanner->handle($planner, $this->accessTokenId($request));

        abort_unless($outcome->data instanceof Planner, 404);

        return $outcome->data;
    }
}
