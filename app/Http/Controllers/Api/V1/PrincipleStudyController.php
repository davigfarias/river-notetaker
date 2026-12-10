<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\BuildPrincipleSessionSummary;
use App\Actions\BuildPrincipleStudyStats;
use App\Actions\CountPrinciplesToStudy;
use App\Actions\FindOpenPrincipleSession;
use App\Actions\FinishPrincipleSession;
use App\Actions\Orchestrators\CompleteExerciseReviewOrchestrator;
use App\Actions\Orchestrators\StartPrincipleSessionOrchestrator;
use App\Actions\Orchestrators\SubmitExerciseAnswerOrchestrator;
use App\Actions\PrepareExercise;
use App\Actions\PreviewPrincipleRatingIntervals;
use App\Actions\ResolveSessionExercise;
use App\Actions\RetryAttemptEvaluation;
use App\Actions\ScopePrinciples;
use App\DTO\AnswerEvaluation;
use App\DTO\PreparedExercise;
use App\DTO\SubmittedAnswer;
use App\Enums\ExerciseType;
use App\Enums\SelfRating;
use App\Exceptions\InvalidAiEvaluation;
use App\Exceptions\InvalidExercisePayload;
use App\Http\Controllers\Controller;
use App\Models\Disciplines;
use App\Models\PrincipleAttempt;
use App\Models\PrincipleCategory;
use App\Models\PrincipleSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Principle study sessions. The session lives on the server (composition, position = rated attempts),
 * so a reload resumes where the user stopped. Everything is filtered by the space (access token).
 */
class PrincipleStudyController extends Controller
{
    /**
     * Setup screen: filters, counts for the chosen cut, 30-day performance and the open session, if any.
     */
    public function setup(Request $request, ScopePrinciples $scope, CountPrinciplesToStudy $count, BuildPrincipleStudyStats $stats, FindOpenPrincipleSession $findOpen): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        [$disciplineId, $categoryId] = $this->cut($request, $accessTokenId);
        $now = CarbonImmutable::now();
        $statsData = $stats->handle($accessTokenId, $now);

        return response()->json(['data' => [
            'open_session_id' => $findOpen->handle($accessTokenId)?->id,
            'disciplines' => Disciplines::query()->where('access_token_id', $accessTokenId)->orderBy('title')->get(['id', 'title'])
                ->map(fn (Disciplines $discipline): array => ['id' => $discipline->id, 'title' => (string) $discipline->title]),
            'categories' => $this->ownedCategories($accessTokenId)->with('principleTopic:id,title')->orderBy('title')->get()
                ->map(fn (PrincipleCategory $category): array => ['id' => $category->id, 'title' => $category->title, 'topic' => (string) $category->principleTopic?->title]),
            'counts' => [
                'discipline' => $scope->handle($accessTokenId, $disciplineId, null)->count(),
                'category' => $scope->handle($accessTokenId, null, $categoryId)->count(),
                'scope' => $scope->handle($accessTokenId, $disciplineId, $categoryId)->count(),
                'to_study' => $count->handle($accessTokenId, $now, $disciplineId, $categoryId),
            ],
            'stats' => [
                'answered' => $statsData->answered,
                'levels' => collect($statsData->levels)->map(fn (array $level, string $label): array => [
                    'label' => $label,
                    'answered' => $level['answered'],
                    'good_rate' => $level['goodRate'],
                ])->values(),
                'agreement' => $statsData->agreement === null ? null : [
                    'compared' => $statsData->agreement['compared'],
                    'same' => $statsData->agreement['same'],
                    'ai_higher' => $statsData->agreement['aiHigher'],
                    'ai_lower' => $statsData->agreement['aiLower'],
                ],
            ],
        ]]);
    }

    /**
     * Start a session for the chosen cut, or, with missed_from_session_id, only with the principles marked "Errei" there.
     */
    public function store(Request $request, StartPrincipleSessionOrchestrator $start, BuildPrincipleSessionSummary $summary): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        [$disciplineId, $categoryId] = $this->cut($request, $accessTokenId);
        $data = $request->validate([
            'include_not_due' => ['sometimes', 'boolean'],
            'missed_from_session_id' => ['sometimes', 'nullable', 'integer'],
        ], ['include_not_due.*' => 'Opção inválida.', 'missed_from_session_id.*' => 'Sessão inválida.']);

        $only = null;

        if (isset($data['missed_from_session_id'])) {
            $previous = $this->ownedSession($accessTokenId, (int) $data['missed_from_session_id']);
            $only = array_values($summary->handle($accessTokenId, $previous->id)->missedPrincipleIds);

            if ($only === []) {
                return response()->json(['message' => 'Nesta sessão você não marcou nenhum "Errei".'], 422);
            }
        }

        $outcome = $start->handle($accessTokenId, $disciplineId, $categoryId, (bool) ($data['include_not_due'] ?? false), $only);

        if (! $outcome->success || ! $outcome->data instanceof PrincipleSession) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['data' => ['id' => $outcome->data->id]], 201);
    }

    /**
     * The session now: the current question (answer key hidden) while open, or the summary once finished.
     * Opening a question may generate it with the AI or swap it for an offline one.
     */
    public function show(Request $request, int $session, FindOpenPrincipleSession $findOpen, ResolveSessionExercise $resolve, BuildPrincipleSessionSummary $summary): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = $this->ownedSession($accessTokenId, $session);
        $open = $findOpen->handle($accessTokenId);

        if ($model->finished_at !== null || $open?->id !== $model->id) {
            $result = $summary->handle($accessTokenId, $model->id);

            return response()->json(['data' => [
                'id' => $model->id,
                'status' => 'finished',
                'summary' => [
                    'answered' => $result->answered,
                    'total_seconds' => $result->totalSeconds,
                    'by_level' => collect($result->byLevel)->map(fn (int $count, string $label): array => ['label' => $label, 'count' => $count])->values(),
                    'missed_count' => count($result->missedPrincipleIds),
                    'next_due_at' => $result->nextDueAt?->toIso8601String(),
                ],
            ]]);
        }

        $index = $open->attempts()->whereNotNull('self_rating')->count();
        $resolve->handle($accessTokenId, $open, $index);
        $open->refresh();
        $item = $open->composition[$index] ?? null;
        $exercise = $item === null ? null : $this->prepare($item);

        return response()->json(['data' => [
            'id' => $open->id,
            'status' => 'open',
            'index' => $index,
            'planned' => count($open->composition ?? []),
            'item' => $exercise === null ? null : [
                'level' => $exercise->type->bloomLevel()->label(),
                'type' => $exercise->type->value,
                'retry' => (bool) ($item['retry'] ?? false),
                'substituted' => (bool) ($item['substituted'] ?? false),
                'question' => $exercise->question,
                'instruction' => $exercise->instruction,
                'requires_answer' => $exercise->requiresAnswer,
                'evaluated_by_ai' => $exercise->type->requiresAiEvaluation(),
                'choices' => $exercise->choices,
            ],
        ]]);
    }

    /**
     * Save the answer to the current question and return the answer key, the AI evaluation (or why there is none)
     * and how many days each rating would schedule.
     */
    public function answer(Request $request, int $session, SubmitExerciseAnswerOrchestrator $submit, PreviewPrincipleRatingIntervals $intervals): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = $this->ownedSession($accessTokenId, $session);
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'answer' => ['nullable', 'string', 'max:5000'],
            'chosen_principle_id' => ['nullable', 'integer'],
            'duration_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
        ], [
            'index.*' => 'Esta sessão mudou. Recarregue a página.',
            'answer.max' => 'A resposta pode ter no máximo 5000 caracteres.',
            'answer.*' => 'Resposta inválida.',
            'chosen_principle_id.*' => 'Escolha inválida.',
            'duration_ms.*' => 'Tempo de resposta inválido.',
        ]);

        $outcome = $submit->handle(
            $accessTokenId,
            $model->id,
            (int) $data['index'],
            isset($data['answer']) ? (string) $data['answer'] : null,
            (int) $data['duration_ms'],
            chosenPrincipleId: isset($data['chosen_principle_id']) ? (int) $data['chosen_principle_id'] : null,
        );

        if (! $outcome->success || ! $outcome->data instanceof SubmittedAnswer) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['data' => $this->feedback($accessTokenId, $outcome->data->attempt, $outcome->data->notice, $intervals)], 201);
    }

    /**
     * "Avaliar de novo": ask the AI again for a written answer it could not evaluate.
     */
    public function retryEvaluation(Request $request, int $attempt, RetryAttemptEvaluation $retry, PreviewPrincipleRatingIntervals $intervals): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = $this->ownedAttempt($accessTokenId, $attempt);
        $outcome = $retry->handle($accessTokenId, $model->id);
        $model->refresh();

        return response()->json(['data' => $this->feedback($accessTokenId, $model, $outcome->success ? null : (string) $outcome->message, $intervals)]);
    }

    /**
     * The user's rating ("Errei", "Difícil", "Bom", "Fácil"): schedules the next review and moves the session on.
     */
    public function rate(Request $request, int $attempt, CompleteExerciseReviewOrchestrator $complete): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = $this->ownedAttempt($accessTokenId, $attempt);
        $data = $request->validate(
            ['rating' => ['required', Rule::enum(SelfRating::class)]],
            ['rating.*' => 'Escolha Errei, Difícil, Bom ou Fácil.'],
        );

        $outcome = $complete->handle($accessTokenId, $model->id, SelfRating::from((string) $data['rating']));

        if (! $outcome->success || ! is_array($outcome->data)) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['data' => ['finished' => (bool) ($outcome->data['finished'] ?? false)]]);
    }

    /**
     * "Encerrar agora": closes the session; what was rated stays saved.
     */
    public function finish(Request $request, int $session, FinishPrincipleSession $finish): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);
        $model = $this->ownedSession($accessTokenId, $session);
        $finish->handle($accessTokenId, $model->id, CarbonImmutable::now());

        return response()->json(['message' => 'Sessão encerrada.']);
    }

    /**
     * Discipline and category of the cut. Only digits from the space count; anything else is "no filter" (setup)
     * or a validation error (store).
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function cut(Request $request, int $accessTokenId): array
    {
        $data = $request->validate([
            'discipline_id' => ['nullable', 'integer', Rule::exists('disciplines', 'id')->where('access_token_id', $accessTokenId)],
            'category_id' => ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($accessTokenId): void {
                if (! is_numeric($value) || ! $this->ownedCategories($accessTokenId)->whereKey((int) $value)->exists()) {
                    $fail('Essa categoria não está nos seus temas.');
                }
            }],
        ], ['discipline_id.*' => 'Essa disciplina não está no seu espaço.', 'category_id.integer' => 'Categoria inválida.']);

        return [
            isset($data['discipline_id']) ? (int) $data['discipline_id'] : null,
            isset($data['category_id']) ? (int) $data['category_id'] : null,
        ];
    }

    /**
     * @return Builder<PrincipleCategory>
     */
    private function ownedCategories(int $accessTokenId): Builder
    {
        return PrincipleCategory::query()->whereHas('principleTopic', fn (Builder $topic) => $topic->where('access_token_id', $accessTokenId));
    }

    private function ownedSession(int $accessTokenId, int $session): PrincipleSession
    {
        $model = PrincipleSession::query()->where('access_token_id', $accessTokenId)->find($session);
        abort_unless($model instanceof PrincipleSession, 404);

        return $model;
    }

    private function ownedAttempt(int $accessTokenId, int $attempt): PrincipleAttempt
    {
        $model = PrincipleAttempt::query()->where('access_token_id', $accessTokenId)->find($attempt);
        abort_unless($model instanceof PrincipleAttempt, 404);

        return $model;
    }

    /**
     * The exercise of a composition item, or null when its principle was deleted.
     *
     * @param  array{principle_id: int, type: string, exercise_id?: int|null}  $item
     */
    private function prepare(array $item): ?PreparedExercise
    {
        try {
            return app(PrepareExercise::class)->handle($item['principle_id'], ExerciseType::from($item['type']), $item['exercise_id'] ?? null);
        } catch (InvalidExercisePayload|ModelNotFoundException) {
            return null;
        }
    }

    /**
     * What the screen shows after an answer: answer key, choice result, AI evaluation, suggested rating and intervals.
     *
     * @return array<string, mixed>
     */
    private function feedback(int $accessTokenId, PrincipleAttempt $attempt, ?string $notice, PreviewPrincipleRatingIntervals $intervals): array
    {
        $exercise = $this->prepare(['principle_id' => $attempt->principle_id, 'type' => $attempt->type->value, 'exercise_id' => $attempt->principle_exercise_id]);

        try {
            $evaluation = $attempt->ai_evaluation === null ? null : AnswerEvaluation::fromArray($attempt->ai_evaluation);
        } catch (InvalidAiEvaluation) {
            $evaluation = null;
        }

        $uncertain = $evaluation?->isUncertain(config()->float('principios.ai.confidence_threshold')) ?? false;
        $suggested = $attempt->type->suggestsRating() && ! $uncertain ? $attempt->ai_suggested_rating : null;
        $choice = $exercise !== null && $exercise->choices !== [] ? [
            'chosen' => (string) (collect($exercise->choices)->firstWhere('principle_id', $attempt->chosen_principle_id)['title'] ?? ''),
            'correct' => $attempt->chosen_principle_id === $exercise->correctPrincipleId,
        ] : null;

        return [
            'attempt_id' => $attempt->id,
            'answer' => $attempt->user_answer,
            'reference_label' => $exercise === null ? 'Gabarito' : $exercise->referenceLabel,
            'reference' => $exercise === null ? '' : $exercise->reference,
            'choice' => $choice,
            'evaluation' => $evaluation === null ? null : [
                'verdict' => $evaluation->verdict->value,
                'verdict_label' => $evaluation->verdict->label(),
                'feedback' => $evaluation->feedback,
                'covered_points' => $evaluation->coveredPoints,
                'missing_points' => $evaluation->missingPoints,
                'misconceptions' => $evaluation->misconceptions,
                'uncertain' => $uncertain,
            ],
            'notice' => $evaluation === null ? $notice : null,
            'can_retry_evaluation' => $evaluation === null && $notice !== null && $attempt->user_answer !== null
                && $attempt->type->requiresAiEvaluation() && ($exercise === null || $exercise->choices === []),
            'suggested_rating' => $suggested?->value,
            'ratings' => collect(SelfRating::cases())->map(fn (SelfRating $rating): array => [
                'value' => $rating->value,
                'label' => $rating->label(),
            ])->values(),
            'intervals' => $intervals->handle($accessTokenId, $attempt->principle_id, CarbonImmutable::now()),
        ];
    }
}
