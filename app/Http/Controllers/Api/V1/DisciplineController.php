<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\GetDisciplines;
use App\Actions\SubActions\CreateDiscipline;
use App\Actions\SubActions\DeleteDiscipline;
use App\Actions\SubActions\UpdateDiscipline;
use App\DTO\DisciplinesDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveDisciplineRequest;
use App\Http\Resources\Api\V1\DisciplineResource;
use App\Models\Disciplines;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class DisciplineController extends Controller
{
    /**
     * Disciplines of the user, by period (no period last) and title.
     */
    public function index(Request $request, GetDisciplines $getDisciplines): JsonResponse
    {
        $outcome = $getDisciplines->handle($this->accessTokenId($request));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return DisciplineResource::collection($outcome->data)->response();
    }

    /**
     * A duplicated title answers 422 on `title`.
     */
    public function store(SaveDisciplineRequest $request, CreateDiscipline $createDiscipline): JsonResponse
    {
        $outcome = $createDiscipline->handle($request->toDto(), $this->accessTokenId($request));

        if (! $outcome->success || ! $outcome->data instanceof Disciplines) {
            throw ValidationException::withMessages(['title' => (string) $outcome->message]);
        }

        return (new DisciplineResource(DisciplinesDTO::fromModel($outcome->data)))
            ->additional(['message' => $outcome->message])
            ->response()
            ->setStatusCode(201);
    }

    public function update(SaveDisciplineRequest $request, int $discipline, UpdateDiscipline $updateDiscipline): JsonResponse
    {
        $model = $this->owned($request, $discipline);

        $outcome = $updateDiscipline->handle($request->toDto($discipline), $this->accessTokenId($request));

        if (! $outcome->success) {
            throw ValidationException::withMessages(['title' => (string) $outcome->message]);
        }

        return (new DisciplineResource(DisciplinesDTO::fromModel($model->refresh())))
            ->additional(['message' => $outcome->message])
            ->response();
    }

    /**
     * A discipline that still has notes cannot be removed: 422.
     */
    public function destroy(Request $request, int $discipline, DeleteDiscipline $deleteDiscipline): Response|JsonResponse
    {
        $this->owned($request, $discipline);

        $outcome = $deleteDiscipline->handle($discipline, $this->accessTokenId($request));

        if (! $outcome->success) {
            return response()->json(['message' => $outcome->message], 422);
        }

        return response()->noContent();
    }

    private function owned(Request $request, int $discipline): Disciplines
    {
        $model = Disciplines::query()->where('access_token_id', $this->accessTokenId($request))->find($discipline);

        abort_unless($model instanceof Disciplines, 404);

        return $model;
    }
}
