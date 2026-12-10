<?php

use App\Models\AccessToken;
use App\Models\ConceptDeck;
use App\Models\ConceptDeckCard;
use App\Models\ConceptRecallCounter;
use App\Models\ConceptReview;
use App\Models\Concepts;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->deck = ConceptDeck::factory()->create(['access_token_id' => $this->space->id, 'name' => 'Salvação']);
    $this->base = "/api/v1/concept-decks/{$this->deck->id}/study";
});

function studyCard(ConceptDeck $deck, int $space, string $term, array $state = []): ConceptDeckCard
{
    $concept = Concepts::query()->create(['access_token_id' => $space, 'term' => $term, 'definition' => "Definição de {$term}."]);

    return ConceptDeckCard::factory()->create(['concept_deck_id' => $deck->id, 'concept_id' => $concept->id, ...$state]);
}

test('the study queue has only active cards and tells empty from all inactive', function () {
    actingWithToken($this->user)->getJson($this->base)->assertOk()
        ->assertJsonPath('data.has_cards', false)->assertJsonCount(0, 'data.cards');

    $inactive = studyCard($this->deck, $this->space->id, 'Expiação', ['is_active' => false]);
    actingWithToken($this->user)->getJson($this->base)->assertOk()
        ->assertJsonPath('data.has_cards', true)->assertJsonCount(0, 'data.cards');

    $active = studyCard($this->deck, $this->space->id, 'Exegese', ['is_starred' => true]);
    actingWithToken($this->user)->getJson($this->base)->assertOk()
        ->assertJsonPath('data.deck.name', 'Salvação')
        ->assertJsonCount(1, 'data.cards')
        ->assertJsonPath('data.cards.0.id', $active->id)
        ->assertJsonPath('data.cards.0.term', 'Exegese')
        ->assertJsonPath('data.cards.0.is_starred', true);

    $theirs = ConceptDeck::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    actingWithToken($this->user)->getJson("/api/v1/concept-decks/{$theirs->id}/study")->assertNotFound();
});

test('answer records the review and undo restores the counters', function () {
    $card = studyCard($this->deck, $this->space->id, 'Exegese');

    actingWithToken($this->user)->postJson("{$this->base}/answers", ['card_id' => $card->id, 'result' => 'talvez'])->assertUnprocessable();

    $first = actingWithToken($this->user)->postJson("{$this->base}/answers", ['card_id' => $card->id, 'result' => 'forgot'])
        ->assertCreated()->json('data.review_id');
    $second = actingWithToken($this->user)->postJson("{$this->base}/answers", ['card_id' => $card->id, 'result' => 'remembered'])
        ->assertCreated()->json('data.review_id');

    $counter = fn () => ConceptRecallCounter::query()->where('access_token_id', $this->space->id)->where('concept_id', $card->concept_id)->firstOrFail();
    expect($counter()->aced_count)->toBe(1)->and($counter()->missed_count)->toBe(1);

    actingWithToken($this->user)->deleteJson("{$this->base}/answers/{$second}")->assertOk()->assertJsonPath('message', 'Resposta desfeita.');
    expect($counter()->aced_count)->toBe(0)->and($counter()->missed_count)->toBe(1)
        ->and(ConceptReview::query()->whereKey($second)->exists())->toBeFalse();

    actingWithToken($this->user)->deleteJson("{$this->base}/answers/{$second}")->assertNotFound();

    $lastBefore = ConceptReview::query()->findOrFail($first)->reviewed_at;
    expect($counter()->last_reviewed_at?->toIso8601String())->toBe($lastBefore->toIso8601String());

    actingWithToken($this->user)->deleteJson("{$this->base}/answers/{$first}")->assertOk();
    expect($counter()->aced_count)->toBe(0)->and($counter()->missed_count)->toBe(0)->and($counter()->last_reviewed_at)->toBeNull();
});

test('a card removed from the deck answers 404, and another space cannot undo', function () {
    $card = studyCard($this->deck, $this->space->id, 'Exegese');
    $reviewId = actingWithToken($this->user)->postJson("{$this->base}/answers", ['card_id' => $card->id, 'result' => 'remembered'])->json('data.review_id');

    $card->delete();
    actingWithToken($this->user)->postJson("{$this->base}/answers", ['card_id' => $card->id, 'result' => 'remembered'])->assertNotFound();

    $otherSpace = AccessToken::factory()->create();
    $other = User::factory()->create(['access_token_id' => $otherSpace->id]);
    $otherDeck = ConceptDeck::factory()->create(['access_token_id' => $otherSpace->id]);
    actingWithToken($other)->deleteJson("/api/v1/concept-decks/{$otherDeck->id}/study/answers/{$reviewId}")->assertNotFound();
    expect(ConceptReview::query()->whereKey($reviewId)->exists())->toBeTrue();
});
