<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\AddConceptsToDeck;
use App\Actions\CreateConceptDeck;
use App\Actions\DeleteConceptDeck;
use App\Actions\FindConceptCardsToStudy;
use App\Actions\Orchestrators\AnswerConceptCardOrchestrator;
use App\Actions\Orchestrators\BuildConceptStudyStatsOrchestrator;
use App\Actions\Orchestrators\UndoConceptAnswerOrchestrator;
use App\Actions\RemoveCardsFromDeck;
use App\Actions\RenameConceptDeck;
use App\Actions\SetDeckCardsActiveState;
use App\Actions\ToggleDeckCardStar;
use App\DTO\ConceptAnswerData;
use App\Enums\ConceptActivityRange;
use App\Enums\ConceptReviewResult;
use App\Http\Controllers\Controller;
use App\Models\ConceptDeck;
use App\Models\ConceptDeckCard;
use App\Models\ConceptRecallCounter;
use App\Models\ConceptReview;
use App\Support\Outcome;
use App\Support\TextNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Concept decks of the data space: the "Decks" tab (stats + list) and the deck page (cards, picker).
 * The picker lists concepts with GET /concepts?search|letter, already scoped to the owner.
 */
class ConceptDeckController extends Controller
{
    /** Same cap as AddConceptsToDeck::MAX_PER_CALL. */
    private const MAX_IDS = 500;

    private const NAME_RULES = ['required', 'string', 'max:60'];

    private const NAME_MESSAGES = [
        'name.required' => 'Digite um nome para o deck.',
        'name.max' => 'O nome do deck pode ter no máximo 60 caracteres.',
    ];

    public function index(Request $request, BuildConceptStudyStatsOrchestrator $stats): JsonResponse
    {
        $data = $request->validate(
            ['range' => ['nullable', Rule::enum(ConceptActivityRange::class)]],
            ['range.*' => 'Escolha um período válido.'],
        );
        $range = ConceptActivityRange::tryFrom((string) ($data['range'] ?? '')) ?? ConceptActivityRange::Week;
        $result = $stats->handle($this->accessTokenId($request), $range);

        return response()->json(['data' => [
            'to_reinforce' => $result->toReinforce,
            'reviewed_today' => $result->reviewedToday,
            'remembered_today_percent' => $result->rememberedTodayPercent,
            'streak' => ['days' => $result->streak->days, 'last7' => array_values($result->streak->last7)],
            'activity' => array_values($result->activity),
            'decks' => array_map(fn (array $deck): array => [
                'id' => $deck['id'],
                'name' => $deck['name'],
                'meta' => $deck['meta'],
                'urgent' => $deck['urgent'],
                'cards_count' => $deck['cardsCount'],
                'active_count' => $deck['activeCount'],
                'last_reviewed_at' => $deck['lastReviewedAt'] instanceof CarbonInterface ? $deck['lastReviewedAt']->toIso8601String() : null,
            ], array_values($result->decks)),
        ]]);
    }

    public function store(Request $request, CreateConceptDeck $create): JsonResponse
    {
        $data = $request->validate(['name' => self::NAME_RULES], self::NAME_MESSAGES);
        $outcome = $create->handle((string) $data['name'], $this->accessTokenId($request));

        if (! $outcome->success || ! $outcome->data instanceof ConceptDeck) {
            return $this->nameError($outcome);
        }

        return response()->json(['data' => ['id' => $outcome->data->id], 'message' => (string) $outcome->message], 201);
    }

    /**
     * Every card (active or not), sorted by term ignoring case and accents. The web hides the inactive ones.
     */
    public function show(Request $request, int $deck): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $cards = $model->cards()->with('concept')->get()
            ->filter(fn (ConceptDeckCard $card): bool => $card->concept !== null)
            ->sortBy(fn (ConceptDeckCard $card): string => TextNormalizer::fold((string) $card->concept?->term))
            ->values();

        return response()->json(['data' => [
            'id' => $model->id,
            'name' => $model->name,
            'cards' => $cards->map(fn (ConceptDeckCard $card): array => [
                'id' => $card->id,
                'concept_id' => $card->concept_id,
                'term' => (string) $card->concept?->term,
                'definition' => (string) $card->concept?->definition,
                'is_active' => $card->is_active,
                'is_starred' => $card->is_starred,
            ]),
        ]]);
    }

    public function update(Request $request, int $deck, RenameConceptDeck $rename): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $data = $request->validate(['name' => self::NAME_RULES], self::NAME_MESSAGES);
        $outcome = $rename->handle($model->id, (string) $data['name'], $this->accessTokenId($request));

        if (! $outcome->success) {
            return $this->nameError($outcome);
        }

        return response()->json(['data' => ['id' => $model->id, 'name' => $model->fresh()?->name], 'message' => (string) $outcome->message]);
    }

    public function destroy(Request $request, int $deck, DeleteConceptDeck $delete): JsonResponse
    {
        $model = $this->owned($request, $deck);

        return $this->respond($delete->handle($model->id, $this->accessTokenId($request)));
    }

    /**
     * Only concepts of the owner's Dictionary can enter a deck. Concepts already there are ignored.
     */
    public function addCards(Request $request, int $deck, AddConceptsToDeck $add): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $data = $request->validate([
            'concept_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'concept_ids.*' => ['integer', 'distinct', Rule::exists('concepts', 'id')->where('access_token_id', $this->accessTokenId($request))],
        ], [
            'concept_ids.required' => 'Marque pelo menos um conceito.',
            'concept_ids.min' => 'Marque pelo menos um conceito.',
            'concept_ids.max' => 'Adicione no máximo '.self::MAX_IDS.' conceitos de uma vez.',
            'concept_ids.*' => 'Um dos conceitos marcados não está no seu Dicionário.',
        ]);

        return $this->respond($add->handle($model->id, array_values((array) $data['concept_ids']), $this->accessTokenId($request)), 201);
    }

    public function removeCards(Request $request, int $deck, RemoveCardsFromDeck $remove): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $cardIds = $this->cardIds($request, $model);

        return $this->respond($remove->handle($model->id, $cardIds, $this->accessTokenId($request)));
    }

    /**
     * Activates or deactivates a set of cards (one card too: the switch on each row).
     */
    public function updateCards(Request $request, int $deck, SetDeckCardsActiveState $setActive): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $cardIds = $this->cardIds($request, $model, ['is_active' => ['required', 'boolean']]);

        return $this->respond($setActive->handle($model->id, $cardIds, $request->boolean('is_active'), $this->accessTokenId($request)));
    }

    public function toggleStar(Request $request, int $deck, int $card, ToggleDeckCardStar $toggle): JsonResponse
    {
        $model = $this->owned($request, $deck);
        abort_unless($model->cards()->whereKey($card)->exists(), 404);
        $outcome = $toggle->handle($card, $this->accessTokenId($request));

        if (! $outcome->success || ! $outcome->data instanceof ConceptDeckCard) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['data' => ['id' => $card, 'is_starred' => $outcome->data->is_starred], 'message' => (string) $outcome->message]);
    }

    /**
     * Study queue: up to 50 active cards, most missed and never studied first (FindConceptCardsToStudy).
     * The session (queue, "Não lembrei" back to the end, undo stack) lives in the browser, like the Livewire snapshot did.
     */
    public function study(Request $request, int $deck, FindConceptCardsToStudy $find): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $cards = $find->handle($this->accessTokenId($request), $model->id)->load('concept')
            ->filter(fn (ConceptDeckCard $card): bool => $card->concept !== null)->values();

        return response()->json(['data' => [
            'deck' => ['id' => $model->id, 'name' => $model->name],
            'has_cards' => $model->cards()->exists(),
            'cards' => $cards->map(fn (ConceptDeckCard $card): array => [
                'id' => $card->id,
                'term' => (string) $card->concept?->term,
                'definition' => (string) $card->concept?->definition,
                'is_starred' => $card->is_starred,
            ]),
        ]]);
    }

    /**
     * "Lembrei" or "Não lembrei" for one card. A card no longer in the deck answers 404.
     */
    public function answer(Request $request, int $deck, AnswerConceptCardOrchestrator $answer): JsonResponse
    {
        $model = $this->owned($request, $deck);
        $data = $request->validate([
            'card_id' => ['required', 'integer'],
            'result' => ['required', Rule::enum(ConceptReviewResult::class)],
        ], ['card_id.*' => 'Cartão inválido.', 'result.*' => 'Responda Lembrei ou Não lembrei.']);
        $card = $model->cards()->whereKey((int) $data['card_id'])->whereHas('concept')->first();
        abort_unless($card instanceof ConceptDeckCard, 404);

        $outcome = $answer->handle($this->accessTokenId($request), $card->concept_id, ConceptReviewResult::from((string) $data['result']));

        if (! $outcome->success || ! $outcome->data instanceof ConceptAnswerData) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['data' => ['review_id' => $outcome->data->reviewId]], 201);
    }

    /**
     * Undo one answer. The counters before it come from the database, not from the browser:
     * one less on the side of that answer, and the last review left for the concept.
     */
    public function undo(Request $request, int $deck, int $review, UndoConceptAnswerOrchestrator $undo): JsonResponse
    {
        $this->owned($request, $deck);
        $accessTokenId = $this->accessTokenId($request);
        $model = ConceptReview::query()->where('access_token_id', $accessTokenId)->find($review);
        abort_unless($model instanceof ConceptReview, 404);

        $counter = ConceptRecallCounter::query()->where('access_token_id', $accessTokenId)->where('concept_id', $model->concept_id)->first();
        $remembered = $model->result === ConceptReviewResult::Remembered;
        $previousLast = ConceptReview::query()
            ->where('access_token_id', $accessTokenId)->where('concept_id', $model->concept_id)->whereKeyNot($model->id)
            ->max('reviewed_at');

        $outcome = $undo->handle(
            $accessTokenId,
            $model->concept_id,
            $model->id,
            max(0, ($counter->aced_count ?? 0) - ($remembered ? 1 : 0)),
            max(0, ($counter->missed_count ?? 0) - ($remembered ? 0 : 1)),
            is_string($previousLast) ? $previousLast : null,
        );

        if (! $outcome->success) {
            return response()->json(['message' => (string) $outcome->message], 422);
        }

        return response()->json(['message' => 'Resposta desfeita.']);
    }

    /**
     * @param  array<string, list<string>>  $extraRules
     * @return list<int>
     */
    private function cardIds(Request $request, ConceptDeck $deck, array $extraRules = []): array
    {
        $data = $request->validate([
            'card_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_IDS],
            'card_ids.*' => ['integer', 'distinct', Rule::exists('concept_deck_cards', 'id')->where('concept_deck_id', $deck->id)],
            ...$extraRules,
        ], [
            'card_ids.required' => 'Marque pelo menos um cartão.',
            'card_ids.min' => 'Marque pelo menos um cartão.',
            'card_ids.max' => 'Marque no máximo 500 cartões de uma vez.',
            'card_ids.*' => 'Um dos cartões marcados não está neste deck.',
            'is_active.*' => 'Diga se os cartões ficam ativos ou não.',
        ]);

        return array_values(array_map(intval(...), (array) $data['card_ids']));
    }

    private function respond(Outcome $outcome, int $status = 200): JsonResponse
    {
        return response()->json(['message' => (string) $outcome->message], $outcome->success ? $status : 422);
    }

    private function nameError(Outcome $outcome): JsonResponse
    {
        $message = (string) $outcome->message;

        return response()->json(['message' => $message, 'errors' => ['name' => [$message]]], 422);
    }

    private function owned(Request $request, int $deck): ConceptDeck
    {
        $model = ConceptDeck::query()->where('access_token_id', $this->accessTokenId($request))->find($deck);

        abort_unless($model instanceof ConceptDeck, 404);

        return $model;
    }
}
