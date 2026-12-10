<?php

use App\Ai\Agents\Conceptualizer;
use App\Ai\Agents\PlainConceptualizer;
use App\Models\AccessToken;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->other = AccessToken::factory()->create();
});

test('the dictionary lists, creates and edits only concepts of this space', function () {
    Concepts::query()->create(['access_token_id' => $this->space->id, 'term' => 'Graça comum', 'definition' => 'Favor geral de Deus.']);
    Concepts::query()->create(['access_token_id' => $this->space->id, 'term' => 'Justificação', 'definition' => 'Declaração de justo.']);
    $theirs = Concepts::query()->create(['access_token_id' => $this->other->id, 'term' => 'Graça alheia', 'definition' => 'De outro espaço.']);

    actingWithToken($this->user)->getJson('/api/v1/concepts')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.mode', 'recent');
    actingWithToken($this->user)->getJson('/api/v1/concepts?letter=G')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.term', 'Graça comum');
    actingWithToken($this->user)->getJson('/api/v1/concepts?search=Graça')->assertOk()->assertJsonCount(1, 'data');

    actingWithToken($this->user)->postJson('/api/v1/concepts', ['term' => 'Fé', 'definition' => 'x'])
        ->assertUnprocessable()->assertJsonPath('errors.term.0', 'O termo precisa ter pelo menos 5 caracteres.');
    actingWithToken($this->user)->postJson('/api/v1/concepts', ['term' => 'Santificação', 'definition' => 'Obra contínua do Espírito.'])->assertCreated();
    expect(Concepts::query()->where('term', 'Santificação')->value('access_token_id'))->toBe($this->space->id);

    actingWithToken($this->user)->getJson("/api/v1/concepts/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->patchJson("/api/v1/concepts/{$theirs->id}", ['term' => 'Tomado', 'definition' => 'Não pode mudar.'])->assertNotFound();
});

test('related concepts link both ways, only inside the space', function () {
    $a = Concepts::query()->create(['access_token_id' => $this->space->id, 'term' => 'Exegese', 'definition' => 'Tirar o sentido.']);
    $b = Concepts::query()->create(['access_token_id' => $this->space->id, 'term' => 'Hermenêutica', 'definition' => 'Regras de leitura.']);
    $theirs = Concepts::query()->create(['access_token_id' => $this->other->id, 'term' => 'Eisegese', 'definition' => 'Pôr sentido.']);

    actingWithToken($this->user)->postJson("/api/v1/concepts/{$a->id}/related", ['related_id' => $theirs->id])
        ->assertUnprocessable()->assertJsonPath('errors.related_id.0', 'Esse conceito não está no seu Dicionário.');
    actingWithToken($this->user)->postJson("/api/v1/concepts/{$a->id}/related", ['related_id' => $a->id])->assertUnprocessable();
    actingWithToken($this->user)->postJson("/api/v1/concepts/{$a->id}/related", ['related_id' => $b->id])->assertCreated();

    actingWithToken($this->user)->getJson("/api/v1/concepts/{$b->id}")->assertOk()->assertJsonPath('data.related.0.term', 'Exegese');

    actingWithToken($this->user)->deleteJson("/api/v1/concepts/{$a->id}/related/{$b->id}")->assertOk();
    expect($b->relatedConcepts()->count())->toBe(0);
});

test('concepts saved in a note get the note owner', function () {
    $discipline = Disciplines::factory()->create(['access_token_id' => $this->space->id]);
    $id = actingWithToken($this->user)->postJson("/api/v1/disciplines/{$discipline->id}/notes", [
        'title' => 'Aula nova', 'type' => 'text', 'concepts' => [['term' => 'Graça eficaz', 'definition' => 'Graça que alcança o fim.']],
    ])->assertCreated()->json('data.id');

    expect(Notes::query()->findOrFail($id)->concepts()->value('access_token_id'))->toBe($this->space->id);
});

test('define with AI: off by config, daily limit of 20 clicks, two definitions', function () {
    config(['conceitos.ai.enabled' => false]);
    actingWithToken($this->user)->postJson('/api/v1/concepts/definitions', ['term' => 'Expiação'])
        ->assertUnprocessable()->assertJsonPath('message', 'A definição com IA está desligada. Escreva a definição à mão.');

    config(['conceitos.ai.enabled' => true]);
    Conceptualizer::fake(['Satisfação da justiça divina pela morte de Cristo.']);
    PlainConceptualizer::fake(['Jesus pagou a dívida do pecado.']);
    actingWithToken($this->user)->postJson('/api/v1/concepts/definitions', ['term' => 'Expiação'])
        ->assertOk()->assertJsonPath('data.plain', 'Jesus pagou a dívida do pecado.');

    Cache::put("conceitos:ai:{$this->space->id}:".now()->toDateString(), 20, now()->endOfDay());
    actingWithToken($this->user)->postJson('/api/v1/concepts/definitions', ['term' => 'Expiação'])->assertStatus(429);
});
