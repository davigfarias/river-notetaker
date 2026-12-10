<?php

use App\Models\AccessToken;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\PrincipleTopic;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->discipline = Disciplines::factory()->create(['access_token_id' => $this->space->id]);
    $this->note = Notes::factory()->create(['access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'title' => 'Aula 1', 'summary' => 'Antes.', 'tags' => []]);
});

test('note update changes only the fields sent and refuses the others', function () {
    $otherDiscipline = Disciplines::factory()->create(['access_token_id' => $this->space->id]);

    actingWithToken($this->user)->patchJson("/api/v1/notes/{$this->note->id}", [
        'title' => 'Aula 1 revista', 'impressions' => 'Gostei.', 'summary' => '   ', 'tags' => ['Português'],
        'discipline_id' => $otherDiscipline->id, 'access_token_id' => 999, 'review_stage' => 9,
    ])->assertOk()->assertJsonPath('message', 'Nota atualizada.');

    $this->note->refresh();
    expect($this->note->title)->toBe('Aula 1 revista')
        ->and($this->note->impressions)->toBe('Gostei.')
        ->and($this->note->summary)->toBeNull()
        ->and($this->note->tags)->toBe(['Português'])
        ->and($this->note->discipline_id)->toBe($this->discipline->id)
        ->and($this->note->access_token_id)->toBe($this->space->id);

    actingWithToken($this->user)->patchJson("/api/v1/notes/{$this->note->id}", ['title' => 'ab', 'tags' => ['Inventada']])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 3 caracteres.')
        ->assertJsonPath('errors', fn (array $errors) => ($errors['tags.0'][0] ?? null) === 'Essa etiqueta não existe. Escolha uma da lista.');

    actingWithToken($this->user)->patchJson("/api/v1/notes/{$this->note->id}", ['impressions' => str_repeat('a', 100001)])
        ->assertUnprocessable()->assertJsonPath('errors.impressions.0', 'As impressões ficaram grandes demais. Divida em partes menores.');
});

test('concepts and advices are created and edited inside the note', function () {
    $created = actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/concepts", ['term' => ' Graça comum ', 'definition' => 'Favor de Deus a todos.'])
        ->assertCreated()->assertJsonPath('data.term', 'Graça comum');

    actingWithToken($this->user)->patchJson('/api/v1/concepts/'.$created->json('data.id'), ['term' => 'Graça especial', 'definition' => 'Favor que salva.'])
        ->assertOk()->assertJsonPath('data.term', 'Graça especial');

    actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/concepts", ['term' => 'Fé', 'definition' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors(['term', 'definition']);

    actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/pastoral-advices", ['category' => 'Luto', 'advice' => 'Ouvir antes de falar.'])
        ->assertCreated()->assertJsonPath('data.category', 'Luto');

    expect($this->note->pastoral_advice()->value('access_token_id'))->toBe($this->space->id);
});

test('principle topics are linked and unlinked once each', function () {
    $topic = PrincipleTopic::factory()->create(['access_token_id' => $this->space->id]);

    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics", ['principle_topic_id' => $topic->id])->assertOk();
    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics", ['principle_topic_id' => $topic->id])->assertOk();
    expect($this->discipline->principleTopics()->count())->toBe(1);

    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics", ['principle_topic_id' => 99999])
        ->assertUnprocessable()->assertJsonPath('errors.principle_topic_id.0', 'Esse tema não existe mais. Recarregue a página.');

    actingWithToken($this->user)->deleteJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics/{$topic->id}")->assertOk();
    expect($this->discipline->principleTopics()->count())->toBe(0);
});

test('another data space gets 404 on every edit', function () {
    $stranger = User::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    $concept = Concepts::create(['note_id' => $this->note->id, 'term' => 'Graça comum', 'definition' => 'Favor de Deus a todos.']);
    $topic = PrincipleTopic::factory()->create(['access_token_id' => $this->space->id]);

    actingWithToken($stranger)->patchJson("/api/v1/notes/{$this->note->id}", ['title' => 'Invadida'])->assertNotFound();
    actingWithToken($stranger)->postJson("/api/v1/notes/{$this->note->id}/concepts", ['term' => 'Termo X', 'definition' => 'Definição X'])->assertNotFound();
    actingWithToken($stranger)->patchJson("/api/v1/concepts/{$concept->id}", ['term' => 'Termo X', 'definition' => 'Definição X'])->assertNotFound();
    actingWithToken($stranger)->postJson("/api/v1/notes/{$this->note->id}/pastoral-advices", ['category' => 'Luto', 'advice' => 'Conselho X'])->assertNotFound();
    actingWithToken($stranger)->postJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics", ['principle_topic_id' => $topic->id])->assertNotFound();
    actingWithToken($stranger)->deleteJson("/api/v1/disciplines/{$this->discipline->id}/principle-topics/{$topic->id}")->assertNotFound();

    expect($this->note->refresh()->title)->toBe('Aula 1')->and($concept->refresh()->term)->toBe('Graça comum');
});
