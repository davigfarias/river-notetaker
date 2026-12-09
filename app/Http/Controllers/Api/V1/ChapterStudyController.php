<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orchestrators\BuildChapterResultsOrchestrator;
use App\DTO\AnswerSegment;
use App\DTO\ChapterResultsData;
use App\DTO\ClozeResultSegment;
use App\DTO\QuestionResultRow;
use App\Http\Controllers\Controller;
use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\ReferenceMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Review (questions with answers) and results (latest attempt of each question) of one chapter.
 */
class ChapterStudyController extends Controller
{
    /**
     * Questions of the chapter, in order, with the reference answer. Empty list when the chapter has none.
     */
    public function questions(Request $request, int $referenceMaterial, int $chapter): JsonResponse
    {
        $model = $this->owned($request, $referenceMaterial, $chapter);

        return response()->json([
            'data' => $model->questions->map(fn (Question $question): array => [
                'id' => $question->id,
                'prompt' => $question->prompt,
                'reference_answer' => $question->reference_answer,
            ])->values(),
            'meta' => $this->context($model),
        ]);
    }

    /**
     * Each row: `score` (0–100, null when skipped), `answer_segments` (words of the answer, `matched` false = not in the
     * reference) or `cloze_segments` (fill-in-the-blank attempts). Empty `data` = nothing answered yet.
     */
    public function results(Request $request, int $referenceMaterial, int $chapter, BuildChapterResultsOrchestrator $buildResults): JsonResponse
    {
        $model = $this->owned($request, $referenceMaterial, $chapter);
        $outcome = $buildResults->handle($model, AccessToken::query()->findOrFail($this->accessTokenId($request)));

        abort_unless($outcome->success && $outcome->data instanceof ChapterResultsData, 500, (string) $outcome->message);

        return response()->json([
            'data' => array_map(fn (QuestionResultRow $row): array => [
                'position' => $row->position,
                'prompt' => $row->prompt,
                'reference_answer' => $row->referenceAnswer,
                'score' => $row->score,
                'skipped' => $row->skipped,
                'answer_segments' => array_map(fn (AnswerSegment $segment): array => ['matched' => $segment->matched, 'text' => $segment->text], $row->answerSegments),
                'cloze_segments' => $row->clozeSegments === null ? null : array_map(fn (ClozeResultSegment $segment): array => [
                    'blank' => $segment->blank,
                    'text' => $segment->text,
                    'given' => $segment->given,
                    'expected' => $segment->expected,
                    'correct' => $segment->correct,
                ], $row->clozeSegments),
            ], $outcome->data->rows),
            'meta' => [
                ...$this->context($model),
                'average_score' => $outcome->data->averageScore,
                'question_count' => $outcome->data->questionCount,
            ],
        ]);
    }

    private function owned(Request $request, int $referenceMaterial, int $chapter): Chapter
    {
        $model = Chapter::query()
            ->with('referenceMaterial:id,title,access_token_id')
            ->where('reference_material_id', $referenceMaterial)
            ->whereHas('referenceMaterial', fn ($query) => $query->where('access_token_id', $this->accessTokenId($request)))
            ->find($chapter);

        abort_unless($model instanceof Chapter && $model->referenceMaterial instanceof ReferenceMaterial, 404);

        return $model;
    }

    /**
     * @return array{reference_material: array{id: int, title: string}, chapter: array{id: int, title: string}}
     */
    private function context(Chapter $chapter): array
    {
        $work = $chapter->referenceMaterial;

        return [
            'reference_material' => ['id' => $chapter->reference_material_id, 'title' => $work instanceof ReferenceMaterial ? $work->title : ''],
            'chapter' => ['id' => $chapter->id, 'title' => $chapter->title],
        ];
    }
}
