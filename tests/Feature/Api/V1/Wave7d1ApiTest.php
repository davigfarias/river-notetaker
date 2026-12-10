<?php

use App\Models\AccessToken;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Principle;
use App\Models\PrincipleCategory;
use App\Models\PrincipleTopic;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->other = AccessToken::factory()->create();
    $this->topic = PrincipleTopic::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Hermenêutica', 'slug' => 'hermeneutica']);
    $this->theirs = PrincipleTopic::factory()->create(['access_token_id' => $this->other->id, 'title' => 'Alheio', 'slug' => 'alheio']);
});

test('topics list and page show only the space topics', function () {
    actingWithToken($this->user)->getJson('/api/v1/principle-topics')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'hermeneutica');
    actingWithToken($this->user)->getJson('/api/v1/principle-topics/alheio')->assertNotFound();

    $created = actingWithToken($this->user)->postJson('/api/v1/principle-topics', ['title' => 'Eclesiologia'])->assertCreated()->json('data.id');
    expect(PrincipleTopic::query()->findOrFail($created)->access_token_id)->toBe($this->space->id);

    $mine = Disciplines::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Exegese']);
    $mine->principleTopics()->attach($this->topic->id);
    Disciplines::factory()->create(['access_token_id' => $this->other->id])->principleTopics()->attach($this->topic->id);
    Principle::factory()->create(['principle_topic_id' => $this->topic->id, 'title' => 'Contexto primeiro', 'body' => 'Leia o **contexto**.', 'position' => 0]);

    actingWithToken($this->user)->getJson('/api/v1/principle-topics/hermeneutica')->assertOk()
        ->assertJsonPath('data.title', 'Hermenêutica')
        ->assertJsonCount(1, 'data.disciplines')
        ->assertJsonPath('data.principles.0.title', 'Contexto primeiro')
        ->assertJsonPath('data.principles.0.due_at', null)
        ->assertJsonPath('data.principles.0.levels.lembrar', null)
        ->assertJsonPath('data.other_topics.0.title', 'Eclesiologia');

    actingWithToken($this->user)->postJson("/api/v1/disciplines/{$mine->id}/principle-topics", ['principle_topic_id' => $this->theirs->id])->assertUnprocessable();
});

test('add text and concept principles, edit text only, validation in Portuguese', function () {
    $base = "/api/v1/principle-topics/{$this->topic->id}/principles";

    actingWithToken($this->user)->postJson($base, ['type' => 'text', 'title' => 'ab', 'body' => ''])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 3 caracteres.')->assertJsonPath('errors.body.0', 'Escreva o princípio.');
    actingWithToken($this->user)->postJson($base, ['type' => 'text', 'title' => 'Sola Gratia', 'body' => 'Só pela graça.'])
        ->assertCreated()->assertJsonPath('message', 'Princípio adicionado ao tema.');

    $mine = Concepts::query()->create(['access_token_id' => $this->space->id, 'term' => 'Exegese', 'definition' => 'Tirar o sentido.']);
    $foreign = Concepts::query()->create(['access_token_id' => $this->other->id, 'term' => 'Alheio', 'definition' => 'De outro.']);
    actingWithToken($this->user)->postJson($base, ['type' => 'concept', 'concept_id' => $foreign->id])
        ->assertUnprocessable()->assertJsonPath('errors.concept_id.0', 'Esse conceito não está no seu Dicionário.');
    actingWithToken($this->user)->postJson($base, ['type' => 'concept', 'concept_id' => $mine->id])->assertCreated();
    actingWithToken($this->user)->postJson($base, ['type' => 'concept', 'concept_id' => $mine->id])
        ->assertUnprocessable()->assertJsonPath('message', 'Este conceito já está neste tema.');

    $text = Principle::query()->where('title', 'Sola Gratia')->firstOrFail();
    $concept = Principle::query()->where('concept_id', $mine->id)->firstOrFail();
    actingWithToken($this->user)->patchJson("/api/v1/principles/{$text->id}", ['title' => 'Sola Gratia!', 'body' => 'Só pela graça, sempre.'])->assertOk();
    actingWithToken($this->user)->patchJson("/api/v1/principles/{$concept->id}", ['title' => 'Novo', 'body' => 'Não pode.'])->assertUnprocessable();

    actingWithToken($this->user)->postJson("/api/v1/principle-topics/{$this->theirs->id}/principles", ['type' => 'text', 'title' => 'Invasão', 'body' => 'Não pode entrar.'])->assertNotFound();
});

test('categories, reorder, move to own topic and delete; never across spaces', function () {
    $principle = Principle::factory()->create(['principle_topic_id' => $this->topic->id, 'position' => 0]);
    $theirPrinciple = Principle::factory()->create(['principle_topic_id' => $this->theirs->id]);
    $foreignCategory = PrincipleCategory::factory()->create(['principle_topic_id' => $this->theirs->id]);

    actingWithToken($this->user)->postJson("/api/v1/principle-topics/{$this->topic->id}/categories", ['title' => 'Or'])
        ->assertUnprocessable()->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 3 caracteres.');
    actingWithToken($this->user)->postJson("/api/v1/principle-topics/{$this->topic->id}/categories", ['title' => 'Ordo salutis'])
        ->assertCreated()->assertJsonPath('message', "Categoria 'Ordo salutis' criada.");
    $category = PrincipleCategory::query()->where('title', 'Ordo salutis')->firstOrFail();

    actingWithToken($this->user)->patchJson("/api/v1/principles/{$principle->id}/position", ['position' => 0, 'category_id' => $foreignCategory->id])->assertUnprocessable();
    actingWithToken($this->user)->patchJson("/api/v1/principles/{$principle->id}/position", ['position' => 0, 'category_id' => $category->id])->assertOk();
    expect($principle->fresh()->principle_category_id)->toBe($category->id);

    actingWithToken($this->user)->deleteJson("/api/v1/principle-categories/{$foreignCategory->id}")->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/principle-categories/{$category->id}")->assertOk();
    expect($principle->fresh()->principle_category_id)->toBeNull();

    actingWithToken($this->user)->postJson("/api/v1/principles/{$principle->id}/move", ['principle_topic_id' => $this->theirs->id])->assertUnprocessable();
    $second = PrincipleTopic::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Teologia', 'slug' => 'teologia']);
    actingWithToken($this->user)->postJson("/api/v1/principles/{$principle->id}/move", ['principle_topic_id' => $second->id])
        ->assertOk()->assertJsonPath('message', 'Movido para Teologia.');

    actingWithToken($this->user)->deleteJson("/api/v1/principles/{$theirPrinciple->id}")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/principles/{$theirPrinciple->id}")->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/principles/{$principle->id}")->assertOk()->assertJsonPath('message', 'Removido do tema.');
});
