<?php

use App\Models\AccessToken;
use App\Models\ConceptDeck;
use App\Models\ConceptDeckCard;
use App\Models\Concepts;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->other = AccessToken::factory()->create();
});

function concept(int $space, string $term): Concepts
{
    return Concepts::query()->create(['access_token_id' => $space, 'term' => $term, 'definition' => "Definição de {$term}."]);
}

test('the decks tab lists stats and only decks of this space', function () {
    $deck = ConceptDeck::factory()->create(['access_token_id' => $this->space->id, 'name' => 'Soteriologia']);
    ConceptDeckCard::factory()->create(['concept_deck_id' => $deck->id, 'concept_id' => concept($this->space->id, 'Graça')->id]);
    ConceptDeckCard::factory()->inactive()->create(['concept_deck_id' => $deck->id, 'concept_id' => concept($this->space->id, 'Fé salvadora')->id]);
    ConceptDeck::factory()->create(['access_token_id' => $this->other->id, 'name' => 'Alheio']);

    actingWithToken($this->user)->getJson('/api/v1/concept-decks?range=30d')->assertOk()
        ->assertJsonPath('data.to_reinforce', 0)
        ->assertJsonPath('data.remembered_today_percent', null)
        ->assertJsonPath('data.streak.days', 0)
        ->assertJsonCount(7, 'data.streak.last7')
        ->assertJsonCount(4, 'data.activity')
        ->assertJsonCount(1, 'data.decks')
        ->assertJsonPath('data.decks.0.name', 'Soteriologia')
        ->assertJsonPath('data.decks.0.cards_count', 2)
        ->assertJsonPath('data.decks.0.active_count', 1)
        ->assertJsonPath('data.decks.0.last_reviewed_at', null);

    actingWithToken($this->user)->getJson('/api/v1/concept-decks?range=ano')->assertUnprocessable();
});

test('create and rename check empty, long and duplicate names', function () {
    actingWithToken($this->user)->postJson('/api/v1/concept-decks', ['name' => ''])
        ->assertUnprocessable()->assertJsonPath('errors.name.0', 'Digite um nome para o deck.');
    actingWithToken($this->user)->postJson('/api/v1/concept-decks', ['name' => str_repeat('a', 61)])
        ->assertUnprocessable()->assertJsonPath('errors.name.0', 'O nome do deck pode ter no máximo 60 caracteres.');

    $id = actingWithToken($this->user)->postJson('/api/v1/concept-decks', ['name' => '  Soteriologia '])
        ->assertCreated()->assertJsonPath('message', "Deck 'Soteriologia' criado.")->json('data.id');

    actingWithToken($this->user)->postJson('/api/v1/concept-decks', ['name' => 'SOTERIOLÓGIA'])
        ->assertUnprocessable()->assertJsonPath('errors.name.0', "Você já tem um deck chamado 'SOTERIOLÓGIA'. Escolha outro nome.");

    $second = actingWithToken($this->user)->postJson('/api/v1/concept-decks', ['name' => 'Cristologia'])->assertCreated()->json('data.id');
    actingWithToken($this->user)->patchJson("/api/v1/concept-decks/{$second}", ['name' => 'soteriologia'])->assertUnprocessable();
    actingWithToken($this->user)->patchJson("/api/v1/concept-decks/{$id}", ['name' => 'Salvação'])
        ->assertOk()->assertJsonPath('data.name', 'Salvação');
});

test('another space deck answers 404 everywhere', function () {
    $theirs = ConceptDeck::factory()->create(['access_token_id' => $this->other->id]);
    $card = ConceptDeckCard::factory()->create(['concept_deck_id' => $theirs->id, 'concept_id' => concept($this->other->id, 'Alheio')->id]);

    actingWithToken($this->user)->getJson("/api/v1/concept-decks/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->patchJson("/api/v1/concept-decks/{$theirs->id}", ['name' => 'Meu'])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/concept-decks/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/concept-decks/{$theirs->id}/cards/{$card->id}/star")->assertNotFound();
    expect(ConceptDeck::query()->whereKey($theirs->id)->exists())->toBeTrue();
});

test('cards: add only own concepts, star, deactivate, remove, delete deck keeps concepts', function () {
    $deck = ConceptDeck::factory()->create(['access_token_id' => $this->space->id]);
    $graca = concept($this->space->id, 'Graça');
    $abba = concept($this->space->id, 'Abba');
    $theirs = concept($this->other->id, 'Alheio');
    $base = "/api/v1/concept-decks/{$deck->id}";

    actingWithToken($this->user)->postJson("{$base}/cards", ['concept_ids' => []])->assertUnprocessable();
    actingWithToken($this->user)->postJson("{$base}/cards", ['concept_ids' => [$graca->id, $theirs->id]])
        ->assertUnprocessable()->assertJsonValidationErrors(['concept_ids.1' => 'Um dos conceitos marcados não está no seu Dicionário.']);
    actingWithToken($this->user)->postJson("{$base}/cards", ['concept_ids' => [$graca->id, $abba->id]])
        ->assertCreated()->assertJsonPath('message', '2 conceitos adicionados.');
    actingWithToken($this->user)->postJson("{$base}/cards", ['concept_ids' => [$graca->id]])
        ->assertCreated()->assertJsonPath('message', 'Esses conceitos já estavam no deck.');

    $cards = actingWithToken($this->user)->getJson($base)->assertOk()
        ->assertJsonPath('data.cards.0.term', 'Abba')->assertJsonCount(2, 'data.cards')->json('data.cards');

    actingWithToken($this->user)->postJson("{$base}/cards/{$cards[0]['id']}/star")
        ->assertOk()->assertJsonPath('data.is_starred', true)->assertJsonPath('message', 'Cartão marcado com estrela.');

    actingWithToken($this->user)->patchJson("{$base}/cards", ['card_ids' => [$cards[1]['id']], 'is_active' => false])
        ->assertOk()->assertJsonPath('message', '1 cartão desativado.');
    expect(ConceptDeckCard::query()->findOrFail($cards[1]['id'])->is_active)->toBeFalse();

    $foreign = ConceptDeckCard::factory()->create();
    actingWithToken($this->user)->deleteJson("{$base}/cards", ['card_ids' => [$foreign->id]])->assertUnprocessable();
    actingWithToken($this->user)->deleteJson("{$base}/cards", ['card_ids' => [$cards[0]['id']]])
        ->assertOk()->assertJsonPath('message', '1 conceito tirado do deck.');

    actingWithToken($this->user)->deleteJson($base)->assertOk()->assertJsonPath('message', 'Deck apagado. Os conceitos continuam no Dicionário.');
    expect(ConceptDeck::query()->whereKey($deck->id)->exists())->toBeFalse()
        ->and(Concepts::query()->whereKey([$graca->id, $abba->id])->count())->toBe(2);
});
