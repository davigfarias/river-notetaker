<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateChapter;
use App\Actions\DeleteChapter;
use App\Actions\UpdateChapter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveChapterRequest;
use App\Models\Chapter;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ChapterController extends Controller
{
    /**
     * New chapter at the end of the list.
     */
    public function store(SaveChapterRequest $request, int $referenceMaterial, CreateChapter $createChapter): JsonResponse
    {
        $material = ReferenceMaterial::query()->where('access_token_id', $this->accessTokenId($request))->find($referenceMaterial);

        abort_unless($material instanceof ReferenceMaterial, 404);

        $outcome = $createChapter->handle($material, $request->toData());

        abort_unless($outcome->success && $outcome->data instanceof Chapter, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $outcome->data->id, 'title' => $outcome->data->title], 'message' => $outcome->message], 201);
    }

    public function update(SaveChapterRequest $request, int $chapter, UpdateChapter $updateChapter): JsonResponse
    {
        $outcome = $updateChapter->handle($this->owned($request, $chapter), $request->toData());

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->json(['data' => ['id' => $chapter], 'message' => $outcome->message]);
    }

    /**
     * Deletes the chapter with its questions and attempts.
     */
    public function destroy(Request $request, int $chapter, DeleteChapter $deleteChapter): Response
    {
        $outcome = $deleteChapter->handle($this->owned($request, $chapter));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    private function owned(Request $request, int $chapter): Chapter
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = Chapter::query()->whereHas('referenceMaterial', fn ($query) => $query->where('access_token_id', $accessTokenId))->find($chapter);

        abort_unless($model instanceof Chapter, 404);

        return $model;
    }
}
