<?php

use App\Models\AccessToken;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\ReferenceMaterial;
use App\Models\Tags;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->discipline = Disciplines::factory()->create(['access_token_id' => $this->space->id]);
    Tags::query()->firstOrCreate(['title' => 'Ética']);
});

test('creates a text note with concepts, advices, tags and works of this space', function () {
    $work = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id]);

    $id = actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/notes", [
        'title' => 'Aula 2: graça comum',
        'type' => 'text',
        'tags' => ['Ética'],
        'impressions' => '  ',
        'life_experiences' => 'Vi isso no trabalho.',
        'concepts' => [['term' => 'Graça comum', 'definition' => 'Favor geral de Deus a todos.']],
        'pastoral_advices' => [['category' => 'Trabalho', 'advice' => 'Honre o colega descrente.']],
        'reference_material_ids' => [$work->id],
    ])->assertCreated()->json('data.id');

    $note = Notes::query()->findOrFail($id);
    expect($note->access_token_id)->toBe($this->space->id)
        ->and($note->impressions)->toBeNull()
        ->and($note->tags)->toBe(['Ética'])
        ->and($note->concepts()->count())->toBe(1)
        ->and($note->pastoral_advice()->count())->toBe(1)
        ->and($note->referenceMaterials()->pluck('reference_materials.id')->all())->toBe([$work->id]);
});

test('mind map note drops the texts; bad rows and foreign works are refused', function () {
    $id = actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/notes", ['title' => 'Mapa da aula', 'type' => 'mind_map', 'impressions' => 'ignorado'])
        ->assertCreated()->json('data.id');
    expect(Notes::query()->findOrFail($id)->impressions)->toBeNull();

    $theirs = ReferenceMaterial::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/notes", [
        'title' => 'Ok', 'type' => 'text',
        'concepts' => [['term' => 'Graça', 'definition' => '']],
        'reference_material_ids' => [$theirs->id],
    ])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 3 caracteres.')
        ->assertJsonValidationErrors([
            'concepts.0.definition' => 'Escreva a definição.',
            'reference_material_ids.0' => 'Essa obra não está na sua biblioteca.',
        ]);

    $otherDiscipline = Disciplines::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$otherDiscipline->id}/notes", ['title' => 'Nota', 'type' => 'text'])->assertNotFound();
});

test('concept lookup only sees concepts of this space', function () {
    $mine = Notes::factory()->create(['access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'title' => 'Minha nota']);
    Concepts::query()->create(['access_token_id' => $this->space->id, 'note_id' => $mine->id, 'term' => 'Exegese', 'definition' => 'Tirar o sentido do texto.']);
    $theirs = Notes::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    Concepts::query()->create(['access_token_id' => $theirs->access_token_id, 'note_id' => $theirs->id, 'term' => 'Eisegese', 'definition' => 'Pôr sentido no texto.']);

    actingWithToken($this->user)->getJson('/api/v1/concepts/lookup?term=exegese')->assertOk()->assertJsonPath('data.note.title', 'Minha nota');
    actingWithToken($this->user)->getJson('/api/v1/concepts/lookup?term=Eisegese')->assertOk()->assertJsonPath('data', null);
});
