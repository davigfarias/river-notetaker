<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateQuestion;
use App\Actions\DeleteQuestion;
use App\Actions\RefreshClozeBlanks;
use App\Actions\ReorderQuestion;
use App\Actions\UpdateQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveQuestionRequest;
use App\Models\Chapter;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class QuestionController extends Controller
{
    /**
     * New question at the end of the chapter. Cloze questions get their blanks chosen here.
     */
    public function store(SaveQuestionRequest $request, int $chapter, CreateQuestion $createQuestion, RefreshClozeBlanks $refreshClozeBlanks): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = Chapter::query()->whereHas('referenceMaterial', fn ($query) => $query->where('access_token_id', $accessTokenId))->find($chapter);

        abort_unless($model instanceof Chapter, 404);

        $outcome = $createQuestion->handle($model, $request->toData());

        abort_unless($outcome->success && $outcome->data instanceof Question, 500, (string) $outcome->message);

        $refreshClozeBlanks->handle($outcome->data);

        return response()->json(['data' => ['id' => $outcome->data->id], 'message' => $outcome->message], 201);
    }

    public function update(SaveQuestionRequest $request, int $question, UpdateQuestion $updateQuestion, RefreshClozeBlanks $refreshClozeBlanks): JsonResponse
    {
        $model = $this->owned($request, $question);
        $outcome = $updateQuestion->handle($model, $request->toData());

        abort_unless($outcome->success, 500, (string) $outcome->message);

        $refreshClozeBlanks->handle($model);

        return response()->json(['data' => ['id' => $question], 'message' => $outcome->message]);
    }

    public function destroy(Request $request, int $question, DeleteQuestion $deleteQuestion): Response
    {
        $outcome = $deleteQuestion->handle($this->owned($request, $question));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    /**
     * Moves the question to `position` (0 = first) inside its chapter.
     */
    public function move(Request $request, int $question, ReorderQuestion $reorderQuestion): Response
    {
        $model = $this->owned($request, $question);
        $chapter = $model->chapter;

        abort_unless($chapter instanceof Chapter, 404);

        $last = max($chapter->questions()->count() - 1, 0);

        $request->validate(
            ['position' => ['required', 'integer', 'min:0', "max:{$last}"]],
            ['position.*' => "A posição precisa ser um número entre 0 e {$last}."],
        );

        $outcome = $reorderQuestion->handle($chapter, $model, $request->integer('position'));

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->noContent();
    }

    private function owned(Request $request, int $question): Question
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = Question::query()->with('chapter')->whereHas('chapter.referenceMaterial', fn ($query) => $query->where('access_token_id', $accessTokenId))->find($question);

        abort_unless($model instanceof Question, 404);

        return $model;
    }
}
