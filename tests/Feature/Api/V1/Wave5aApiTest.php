<?php

use App\Models\AccessToken;
use App\Models\Disciplines;
use App\Models\HistoricalEvent;
use App\Models\Notes;
use App\Models\PastoralAdvices;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->otherSpace = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
});

test('options list the fixed choices of the forms', function () {
    actingWithToken($this->user)->getJson('/api/v1/options')
        ->assertOk()
        ->assertJsonPath('data.eras.0', ['value' => 'bc', 'label' => 'a.C.'])
        ->assertJsonPath('data.weekdays.0.value', 1)
        ->assertJsonStructure(['data' => ['historical_natures' => [['value', 'label']], 'discipline_icons']]);
});

test('historical events: list own, search by year, create, update and delete', function () {
    HistoricalEvent::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Reforma', 'start_year' => 1517]);
    HistoricalEvent::factory()->create(['access_token_id' => $this->otherSpace->id, 'title' => 'Alheio', 'start_year' => 1517]);

    actingWithToken($this->user)->getJson('/api/v1/historical-events?search=1517')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Reforma')
        ->assertJsonPath('data.0.period_label', '1517 d.C.');

    $id = actingWithToken($this->user)->postJson('/api/v1/historical-events', [
        'title' => ' Concílio de Niceia ', 'nature' => 'event', 'start_year' => 325, 'start_era' => 'ad',
    ])->assertCreated()->assertJsonPath('data.title', 'Concílio de Niceia')->json('data.id');

    expect(HistoricalEvent::find($id)->access_token_id)->toBe($this->space->id);

    actingWithToken($this->user)->patchJson("/api/v1/historical-events/{$id}", [
        'title' => 'Niceia', 'nature' => 'event', 'start_year' => 325, 'start_era' => 'ad', 'end_year' => 326, 'end_era' => 'ad',
    ])->assertOk()->assertJsonPath('data.period_label', '325–326 d.C.');

    actingWithToken($this->user)->deleteJson("/api/v1/historical-events/{$id}")->assertNoContent();
    expect(HistoricalEvent::find($id))->toBeNull();
});

test('historical event validation answers in portuguese, including end before start', function () {
    actingWithToken($this->user)->postJson('/api/v1/historical-events', [
        'title' => 'X', 'nature' => 'nada', 'start_year' => 100, 'start_era' => 'ad', 'end_year' => 50, 'end_era' => 'ad',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 2 caracteres.')
        ->assertJsonPath('errors.nature.0', 'Escolha um tipo da lista.')
        ->assertJsonPath('errors.end_year.0', 'O ano de fim não pode ser anterior ao ano de início.');
});

test('historical events of another space answer 404 on update and delete', function () {
    $theirs = HistoricalEvent::factory()->create(['access_token_id' => $this->otherSpace->id]);

    actingWithToken($this->user)->patchJson("/api/v1/historical-events/{$theirs->id}", [
        'title' => 'Tentativa', 'nature' => 'event', 'start_year' => 1, 'start_era' => 'ad',
    ])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/historical-events/{$theirs->id}")->assertNotFound();
});

test('pastoral advices: grouped by theme, own only, create stores owner, update and suggestions', function () {
    PastoralAdvices::create(['access_token_id' => $this->space->id, 'category' => 'Casamento', 'advice' => 'Amai-vos.']);
    PastoralAdvices::create(['access_token_id' => $this->otherSpace->id, 'category' => 'Casamento', 'advice' => 'De outro.']);

    actingWithToken($this->user)->getJson('/api/v1/pastoral-advices')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.category', 'Casamento')
        ->assertJsonCount(1, 'data.0.advices');

    $id = actingWithToken($this->user)->postJson('/api/v1/pastoral-advices', ['category' => 'Ansiedade', 'advice' => 'Lançai sobre ele.'])
        ->assertCreated()->assertJsonPath('data.from_note', false)->json('data.id');

    expect(PastoralAdvices::find($id)->access_token_id)->toBe($this->space->id);

    actingWithToken($this->user)->patchJson("/api/v1/pastoral-advices/{$id}", ['category' => 'Ansiedade', 'advice' => 'Não andeis ansiosos.'])
        ->assertOk()->assertJsonPath('data.advice', 'Não andeis ansiosos.');

    actingWithToken($this->user)->getJson('/api/v1/pastoral-advice-categories?q=an')
        ->assertOk()->assertExactJson(['data' => ['Ansiedade']]);
});

test('pastoral advice of another space answers 404 and validation is in portuguese', function () {
    $theirs = PastoralAdvices::create(['access_token_id' => $this->otherSpace->id, 'category' => 'Casamento', 'advice' => 'De outro.']);

    actingWithToken($this->user)->patchJson("/api/v1/pastoral-advices/{$theirs->id}", ['category' => 'Casamento', 'advice' => 'Mudado.'])
        ->assertNotFound();
    expect($theirs->refresh()->advice)->toBe('De outro.');

    actingWithToken($this->user)->postJson('/api/v1/pastoral-advices', ['category' => 'ab', 'advice' => ''])
        ->assertUnprocessable()
        ->assertJsonPath('errors.category.0', 'O tema precisa ter pelo menos 3 caracteres.')
        ->assertJsonPath('errors.advice.0', 'Escreva o conselho.');
});

test('disciplines: list own, create with owner, update, duplicate title is 422', function () {
    Disciplines::factory()->create(['access_token_id' => $this->otherSpace->id, 'title' => 'Alheia']);

    $id = actingWithToken($this->user)->postJson('/api/v1/disciplines', [
        'title' => 'Hermenêutica Bíblica', 'icon' => 'book-open', 'period' => 2, 'class_weekday' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.slug', 'hermeneutica-biblica')
        ->assertJsonPath('data.class_weekday_label', 'Quarta-feira')
        ->json('data.id');

    expect(Disciplines::find($id)->access_token_id)->toBe($this->space->id);

    actingWithToken($this->user)->getJson('/api/v1/disciplines')->assertOk()->assertJsonCount(1, 'data');

    actingWithToken($this->user)->patchJson("/api/v1/disciplines/{$id}", ['title' => 'Hermenêutica', 'icon' => 'scale', 'is_completed' => true])
        ->assertOk()->assertJsonPath('data.is_completed', true)->assertJsonPath('data.period', null);

    actingWithToken($this->user)->postJson('/api/v1/disciplines', ['title' => 'Hermenêutica', 'icon' => 'scale'])
        ->assertUnprocessable()->assertJsonPath('errors.title.0', 'Já existe uma disciplina cadastrada com este título.');
});

test('disciplines: other space is 404, linked notes block delete, empty one is deleted', function () {
    $theirs = Disciplines::factory()->create(['access_token_id' => $this->otherSpace->id]);
    actingWithToken($this->user)->deleteJson("/api/v1/disciplines/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->patchJson("/api/v1/disciplines/{$theirs->id}", ['title' => 'Roubada', 'icon' => 'scale'])->assertNotFound();

    $withNotes = Notes::factory()->create(['access_token_id' => $this->space->id])->discipline;
    actingWithToken($this->user)->deleteJson("/api/v1/disciplines/{$withNotes->id}")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Não é possível excluir esta disciplina, pois existem outros registros vinculados a ela.');

    $empty = Disciplines::factory()->create(['access_token_id' => $this->space->id]);
    actingWithToken($this->user)->deleteJson("/api/v1/disciplines/{$empty->id}")->assertNoContent();
    expect(Disciplines::find($empty->id))->toBeNull();
});

test('discipline validation answers in portuguese', function () {
    actingWithToken($this->user)->postJson('/api/v1/disciplines', ['title' => '', 'icon' => 'foguete', 'period' => 13, 'class_weekday' => 9])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Forneça um título para a sua disciplina')
        ->assertJsonPath('errors.icon.0', 'Escolha um ícone na lista')
        ->assertJsonPath('errors.period.0', 'O período deve ser um número entre 1 e 12')
        ->assertJsonPath('errors.class_weekday.0', 'Escolha um dia da semana válido para a aula');
});

test('search no longer shows pastoral advices of another space', function () {
    PastoralAdvices::create(['access_token_id' => $this->otherSpace->id, 'category' => 'Perdão', 'advice' => 'Perdoai sempre.']);

    actingWithToken($this->user)->getJson('/api/v1/search?q=Perdoai')->assertOk()->assertJsonCount(0, 'data');
});
