<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DismissReadingNoteReview;
use App\Actions\GenerateReadingNoteQuiz;
use App\Actions\GetDismissedReadingNoteReviews;
use App\Actions\GetReadingNote;
use App\Actions\GetReferenceReviewAgenda;
use App\Actions\Orchestrators\SubmitReadingNoteQuizOrchestrator;
use App\Actions\RecordReadingNoteReview;
use App\Actions\ResolveReadingNoteQuizPool;
use App\Actions\RestoreReadingNoteReview;
use App\Actions\SelectReadingNoteQuizQuestionsForSession;
use App\DTO\DueReadingNoteReviewDTO;
use App\DTO\ReferenceReviewAgendaDTO;
use App\Http\Controllers\Controller;
use App\Models\ReferenceMaterial;
use App\Support\ReviewSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Spaced review of a work: notes (`kind` note, works that are not books) and chapter notes (`kind` chapter, books).
 * Flow: GET the queue, POST /quiz to open one item, GET /quiz every 2 s while `status` is `generating`,
 * POST /attempts with the answers. The correct answer never leaves the server before the attempt.
 */
class ReviewController extends Controller
{
    /**
     * Today's queue (8 first, `all=1` for every due item) and the items taken out of it.
     */
    public function index(Request $request, int $referenceMaterial, GetReferenceReviewAgenda $getAgenda, GetDismissedReadingNoteReviews $getDismissed): JsonResponse
    {
        $accessTokenId = $this->accessTokenId($request);

        abort_unless(ReferenceMaterial::query()->where('access_token_id', $accessTokenId)->whereKey($referenceMaterial)->exists(), 404);

        $agenda = $getAgenda->handle($referenceMaterial, $accessTokenId, limit: $request->boolean('all') ? PHP_INT_MAX : GetReferenceReviewAgenda::DEFAULT_LIMIT)->data;
        $dismissed = $getDismissed->handle($referenceMaterial, $accessTokenId)->data;

        abort_unless($agenda instanceof ReferenceReviewAgendaDTO && $dismissed instanceof Collection, 500, 'Não foi possível montar a fila de revisão das anotações.');

        return response()->json(['data' => [
            'due' => $agenda->due->map(fn (DueReadingNoteReviewDTO $item): array => $this->card($item))->values()->all(),
            'total_due' => $agenda->totalDue,
            'hidden_count' => $agenda->hiddenCount(),
            'total_items' => $agenda->totalNotes,
            'dismissed_count' => $agenda->dismissedCount,
            'next_due_at' => $agenda->nextDueAt,
            'dismissed' => $dismissed->whereInstanceOf(DueReadingNoteReviewDTO::class)->map(fn (DueReadingNoteReviewDTO $item): array => $this->card($item))->values()->all(),
        ]]);
    }

    /**
     * Takes a due item out of the queue. The note is kept; DELETE on the same address puts it back.
     */
    public function dismiss(Request $request, string $kind, int $id, DismissReadingNoteReview $dismiss): JsonResponse
    {
        $this->owned($request, $kind, $id);
        $this->ensureInQueue($request, $kind, $id);

        $outcome = $dismiss->handle($id, $this->accessTokenId($request), $kind);

        return response()->json(['message' => $outcome->message], $outcome->success ? 200 : 422);
    }

    public function restore(Request $request, string $kind, int $id, RestoreReadingNoteReview $restore): JsonResponse
    {
        $this->owned($request, $kind, $id);

        $outcome = $restore->handle($id, $this->accessTokenId($request), kind: $kind);

        return response()->json(['message' => $outcome->message], $outcome->success ? 200 : 422);
    }

    /**
     * Opens the review of a due item. `status`: `ready` (questions with shuffled options), `generating` (poll GET
     * on the same address) or `no_content` (chapter without note).
     */
    public function startQuiz(Request $request, string $kind, int $id, GenerateReadingNoteQuiz $generate): JsonResponse
    {
        $subject = $this->owned($request, $kind, $id);
        $this->ensureInQueue($request, $kind, $id);
        $content = ReviewSubject::contentFor($subject);

        if ($content !== '' && $this->pool($kind, $id, $content)->isEmpty()) {
            // ponytail: one generation per item and text every 75 s, so reopening the review does not burn the free AI quota.
            if (Cache::add("quiz-generating:{$kind}:{$id}:".hash('sha256', $content), true, $this->deadlineSeconds())) {
                $outcome = $generate->handle($id, $kind);

                if (! $outcome->success) {
                    Cache::forget("quiz-generating:{$kind}:{$id}:".hash('sha256', $content));

                    return response()->json(['message' => $outcome->message], 422);
                }
            }
        }

        return $this->quizResponse($kind, $id, $subject, $content);
    }

    /**
     * Polling while the questions are generated. Never starts a generation.
     */
    public function showQuiz(Request $request, string $kind, int $id): JsonResponse
    {
        $subject = $this->owned($request, $kind, $id);

        return $this->quizResponse($kind, $id, $subject, ReviewSubject::contentFor($subject));
    }

    /**
     * Checks the answers. `answers` keyed by question id. Empty `question_ids` = "Não lembro" before the
     * questions arrived: the item goes back to the first step. Score >= 70% moves it one step up.
     */
    public function attempt(Request $request, string $kind, int $id, SubmitReadingNoteQuizOrchestrator $submit, RecordReadingNoteReview $record): JsonResponse
    {
        $request->validate([
            'question_ids' => ['present', 'array', 'max:20'],
            'question_ids.*' => ['integer', 'distinct'],
            'answers' => ['nullable', 'array', 'max:20'],
            'answers.*' => ['nullable', 'string', 'max:2000'],
        ], ['question_ids.*' => 'Abra a revisão de novo: as perguntas não conferem.', 'answers.*' => 'Escolha uma das alternativas.']);

        $subject = $this->owned($request, $kind, $id);
        $this->ensureInQueue($request, $kind, $id);
        $accessTokenId = $this->accessTokenId($request);

        $toInt = fn (mixed $value): int => is_numeric($value) ? (int) $value : 0;
        $questionIds = array_values(array_map($toInt, (array) $request->input('question_ids')));

        if ($questionIds === []) {
            $outcome = $record->handle($id, $accessTokenId, false, kind: $kind);

            abort_unless($outcome->success, 422, (string) $outcome->message);

            return response()->json(['data' => ['score' => 0, 'recalled' => false, 'results' => []], 'message' => 'Sem problema: ela volta amanhã.']);
        }

        $pool = $this->pool($kind, $id, ReviewSubject::contentFor($subject))->map(fn (Model $question): int => $toInt($question->getKey()));

        if (array_diff($questionIds, $pool->all()) !== [] || count($questionIds) !== min(config()->integer('quiz.questions_per_session', 4), $pool->count())) {
            throw ValidationException::withMessages(['question_ids' => 'As perguntas mudaram desde que a revisão abriu. Feche e abra a revisão de novo.']);
        }

        /** @var array<int, string> $answers */
        $answers = array_map('strval', array_filter((array) $request->input('answers', []), 'is_string'));
        $outcome = $submit->handle($id, $accessTokenId, $questionIds, $answers, $kind);

        abort_unless($outcome->success && is_array($outcome->data), 422, (string) $outcome->message);

        return response()->json([
            'data' => $outcome->data,
            'message' => $outcome->data['recalled'] ? 'Revisão registrada. Próxima cobrança agendada.' : 'Sem problema: ela volta amanhã.',
        ]);
    }

    private function quizResponse(string $kind, int $id, Model $subject, string $content): JsonResponse
    {
        $status = 'no_content';
        $questions = [];

        if ($content !== '') {
            $pool = $this->pool($kind, $id, $content);
            $status = $pool->isEmpty() ? 'generating' : 'ready';
            $questions = $pool->isEmpty() ? [] : (app(SelectReadingNoteQuizQuestionsForSession::class)->handle($pool)->data ?? []);
        }

        return response()->json(['data' => [
            'status' => $status,
            'deadline_seconds' => $this->deadlineSeconds(),
            'subject' => [
                'id' => $id,
                'kind' => $kind,
                'title' => method_exists($subject, 'displayTitle') ? $subject->displayTitle() : '',
                'location' => $subject->getAttribute('location'),
                'tags' => array_values((array) ($subject->getAttribute('tags') ?? [])),
            ],
            'questions' => $questions,
        ]]);
    }

    /**
     * @return Collection<int, Model>
     */
    private function pool(string $kind, int $id, string $content): Collection
    {
        $pool = app(ResolveReadingNoteQuizPool::class)->handle($id, hash('sha256', $content), $kind)->data;

        return $pool instanceof Collection ? $pool : collect();
    }

    private function owned(Request $request, string $kind, int $id): Model
    {
        $subject = app(GetReadingNote::class)->handle($id, $this->accessTokenId($request), $kind)->data;

        abort_unless($subject instanceof Model, 404);

        return $subject;
    }

    private function ensureInQueue(Request $request, string $kind, int $id): void
    {
        $agenda = app(GetReferenceReviewAgenda::class)->handle(null, $this->accessTokenId($request), limit: PHP_INT_MAX)->data;
        $inQueue = $agenda instanceof ReferenceReviewAgendaDTO
            && $agenda->due->contains(fn (DueReadingNoteReviewDTO $item): bool => $item->id === $id && $item->kind === $kind);

        abort_unless($inQueue, 422, 'Este item não está na fila de revisão de hoje.');
    }

    private function deadlineSeconds(): int
    {
        return config()->integer('quiz.job_timeout', 60) + 15;
    }

    /**
     * @return array<string, mixed>
     */
    private function card(DueReadingNoteReviewDTO $item): array
    {
        return [...$item->toArray(), 'is_overdue' => $item->isOverdue(), 'overdue_label' => $item->overdueLabel()];
    }
}
