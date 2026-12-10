<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orchestrators\BuildChapterResultsOrchestrator;
use App\Actions\Orchestrators\SubmitAnswerOrchestrator;
use App\Actions\Orchestrators\SubmitClozeAnswerOrchestrator;
use App\Actions\RecordQuestionAttempt;
use App\Actions\TokenizeAnswerText;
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
     * Questions to study, in order, WITHOUT the reference answer: the server grades. A cloze question comes as
     * `cloze` pieces: text to show, or a blank (`blank` = word index) to fill. Keywords feed the hints.
     */
    public function study(Request $request, int $referenceMaterial, int $chapter, TokenizeAnswerText $tokenize): JsonResponse
    {
        $model = $this->owned($request, $referenceMaterial, $chapter);

        return response()->json([
            'data' => $model->questions->map(function (Question $question) use ($tokenize): array {
                $blanks = $question->is_cloze ? ($question->cloze_blank_indices ?? []) : [];
                $tokens = $blanks === [] ? null : $tokenize->handle($question->reference_answer)->data;

                return [
                    'id' => $question->id,
                    'prompt' => $question->prompt,
                    'keywords' => collect(explode(',', (string) $question->keywords))->map(fn (string $word): string => trim($word))->filter()->values()->all(),
                    'cloze' => is_array($tokens) ? $this->clozePieces($tokens, $blanks) : null,
                ];
            })->values(),
            'meta' => $this->context($model),
        ]);
    }

    /**
     * One attempt: `skipped: true`, or `blanks` ({word index: text}) for a cloze question, or `answer` text.
     * Saved like the Livewire study page; the score is shown later on the results page.
     */
    public function attempt(
        Request $request,
        int $question,
        SubmitAnswerOrchestrator $submitAnswer,
        SubmitClozeAnswerOrchestrator $submitCloze,
        RecordQuestionAttempt $recordAttempt,
    ): JsonResponse {
        $accessTokenId = $this->accessTokenId($request);
        $model = Question::query()
            ->whereHas('chapter.referenceMaterial', fn ($query) => $query->where('access_token_id', $accessTokenId))
            ->find($question);
        $accessToken = AccessToken::query()->find($accessTokenId);

        abort_unless($model instanceof Question && $accessToken instanceof AccessToken, 404);

        $isCloze = $model->is_cloze && ($model->cloze_blank_indices ?? []) !== [];
        $data = $request->validate([
            'skipped' => ['sometimes', 'boolean'],
            'answer' => [$isCloze || $request->boolean('skipped') ? 'nullable' : 'required', 'string', 'max:10000'],
            'blanks' => ['sometimes', 'array', 'max:500'],
            'blanks.*' => ['nullable', 'string', 'max:200'],
        ], [
            'answer.required' => 'Escreva sua resposta ou clique em Pular por agora.',
            'answer.max' => 'A resposta pode ter no máximo 10000 caracteres.',
            'blanks.*.max' => 'Cada lacuna pode ter no máximo 200 caracteres.',
        ]);

        $outcome = match (true) {
            (bool) ($data['skipped'] ?? false) => $recordAttempt->handle($model, $accessToken, null, null, skipped: true),
            $isCloze => $submitCloze->handle($model, $accessToken, $this->givenBlanks($data['blanks'] ?? [])),
            default => $submitAnswer->handle($model, $accessToken, (string) $data['answer']),
        };

        abort_unless($outcome->success, 500, (string) $outcome->message);

        return response()->json(['message' => 'Resposta registrada.'], 201);
    }

    /**
     * Cloze tokens as pieces to show: the blank words leave only their index.
     *
     * @param  array<mixed>  $tokens
     * @param  array<int, int>  $blanks
     * @return list<array{text: mixed}|array{blank: mixed}>
     */
    private function clozePieces(array $tokens, array $blanks): array
    {
        $pieces = [];

        foreach ($tokens as $token) {
            if (is_array($token)) {
                $pieces[] = ($token['word'] ?? false) && in_array($token['index'] ?? null, $blanks, true)
                    ? ['blank' => $token['index']]
                    : ['text' => $token['text'] ?? ''];
            }
        }

        return $pieces;
    }

    /**
     * @return array<int|string, string>
     */
    private function givenBlanks(mixed $blanks): array
    {
        $given = [];

        foreach ((array) $blanks as $index => $text) {
            $given[$index] = is_string($text) ? $text : '';
        }

        return $given;
    }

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
