<?php

use App\Enums\ExerciseType;
use App\Models\AccessToken;
use App\Models\Disciplines;
use App\Models\Principle;
use App\Models\PrincipleAttempt;
use App\Models\PrincipleCategory;
use App\Models\PrincipleReviewState;
use App\Models\PrincipleSession;
use App\Models\PrincipleTopic;
use App\Models\User;

beforeEach(function () {
    config(['principios.ai.enabled' => false]);
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->other = AccessToken::factory()->create();
    $this->topic = PrincipleTopic::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Hermenêutica']);
    $this->theirs = PrincipleTopic::factory()->create(['access_token_id' => $this->other->id, 'title' => 'Alheio']);
});

test('setup counts only the space principles and rejects a cut from another space', function () {
    $category = PrincipleCategory::factory()->create(['principle_topic_id' => $this->topic->id, 'title' => 'Cristologia']);
    $foreignCategory = PrincipleCategory::factory()->create(['principle_topic_id' => $this->theirs->id]);
    Principle::factory()->count(2)->create(['principle_topic_id' => $this->topic->id, 'principle_category_id' => $category->id]);
    Principle::factory()->create(['principle_topic_id' => $this->topic->id]);
    Principle::factory()->count(4)->create(['principle_topic_id' => $this->theirs->id]);
    $foreignDiscipline = Disciplines::factory()->create(['access_token_id' => $this->other->id]);

    actingWithToken($this->user)->getJson('/api/v1/principle-study')->assertOk()
        ->assertJsonPath('data.open_session_id', null)
        ->assertJsonPath('data.counts.scope', 3)
        ->assertJsonPath('data.counts.to_study', 3)
        ->assertJsonCount(1, 'data.categories')
        ->assertJsonPath('data.categories.0.topic', 'Hermenêutica')
        ->assertJsonPath('data.stats.answered', 0);

    actingWithToken($this->user)->getJson("/api/v1/principle-study?category_id={$category->id}")->assertOk()
        ->assertJsonPath('data.counts.category', 2)->assertJsonPath('data.counts.scope', 2);
    actingWithToken($this->user)->getJson("/api/v1/principle-study?category_id={$foreignCategory->id}")->assertUnprocessable()
        ->assertJsonPath('errors.category_id.0', 'Essa categoria não está nos seus temas.');
    actingWithToken($this->user)->postJson('/api/v1/principle-sessions', ['discipline_id' => $foreignDiscipline->id])->assertUnprocessable()
        ->assertJsonPath('errors.discipline_id.0', 'Essa disciplina não está no seu espaço.');
});

test('a session never picks principles from another space', function () {
    Principle::factory()->count(3)->create(['principle_topic_id' => $this->theirs->id]);

    actingWithToken($this->user)->postJson('/api/v1/principle-sessions')->assertUnprocessable()
        ->assertJsonPath('message', 'Não há princípios para estudar agora.');

    $mine = Principle::factory()->create(['principle_topic_id' => $this->topic->id]);
    $id = actingWithToken($this->user)->postJson('/api/v1/principle-sessions')->assertCreated()->json('data.id');

    expect(collect(PrincipleSession::query()->findOrFail($id)->composition)->pluck('principle_id')->all())->toBe([$mine->id]);
});

test('full flow: question without answer key, answer, rate, summary, review only the missed', function () {
    $principle = Principle::factory()->create(['principle_topic_id' => $this->topic->id, 'title' => 'Cristo é a chave', 'body' => 'Interprete tudo à luz de Cristo.']);
    $id = actingWithToken($this->user)->postJson('/api/v1/principle-sessions')->assertCreated()->json('data.id');
    PrincipleSession::query()->findOrFail($id)->update(['composition' => [['principle_id' => $principle->id, 'type' => ExerciseType::RecallTitleToStatement->value]]]);

    actingWithToken($this->user)->getJson('/api/v1/principle-study')->assertJsonPath('data.open_session_id', $id);
    $question = actingWithToken($this->user)->getJson("/api/v1/principle-sessions/{$id}")->assertOk()
        ->assertJsonPath('data.status', 'open')->assertJsonPath('data.index', 0)->assertJsonPath('data.planned', 1)
        ->assertJsonPath('data.item.retry', false);
    expect($question->getContent())->not->toContain('Interprete tudo à luz de Cristo.');

    $attemptId = actingWithToken($this->user)->postJson("/api/v1/principle-sessions/{$id}/answers", ['index' => 0, 'answer' => 'Ler à luz de Cristo', 'duration_ms' => 4200])
        ->assertCreated()
        ->assertJsonPath('data.reference', 'Interprete tudo à luz de Cristo.')
        ->assertJsonPath('data.evaluation', null)
        ->assertJsonCount(4, 'data.ratings')
        ->json('data.attempt_id');

    actingWithToken($this->user)->postJson("/api/v1/principle-attempts/{$attemptId}/rating", ['rating' => 'nope'])->assertUnprocessable()
        ->assertJsonPath('errors.rating.0', 'Escolha Errei, Difícil, Bom ou Fácil.');
    // "Errei" puts the principle back once at the end of the session (second chance).
    actingWithToken($this->user)->postJson("/api/v1/principle-attempts/{$attemptId}/rating", ['rating' => 'again'])->assertOk()->assertJsonPath('data.finished', false);
    actingWithToken($this->user)->getJson("/api/v1/principle-sessions/{$id}")->assertJsonPath('data.index', 1)->assertJsonPath('data.planned', 2)->assertJsonPath('data.item.retry', true);

    $second = actingWithToken($this->user)->postJson("/api/v1/principle-sessions/{$id}/answers", ['index' => 1, 'answer' => 'De novo', 'duration_ms' => 1000])->json('data.attempt_id');
    actingWithToken($this->user)->postJson("/api/v1/principle-attempts/{$second}/rating", ['rating' => 'good'])->assertJsonPath('data.finished', true);

    actingWithToken($this->user)->getJson("/api/v1/principle-sessions/{$id}")->assertOk()
        ->assertJsonPath('data.status', 'finished')->assertJsonPath('data.summary.answered', 2)->assertJsonPath('data.summary.missed_count', 1);
    expect(PrincipleReviewState::query()->where('access_token_id', $this->space->id)->count())->toBe(1);

    $retry = actingWithToken($this->user)->postJson('/api/v1/principle-sessions', ['missed_from_session_id' => $id])->assertCreated()->json('data.id');
    expect(collect(PrincipleSession::query()->findOrFail($retry)->composition)->pluck('principle_id')->all())->toBe([$principle->id]);
});

test('stale index, finish now and another space sessions', function () {
    Principle::factory()->count(2)->create(['principle_topic_id' => $this->topic->id]);
    $id = actingWithToken($this->user)->postJson('/api/v1/principle-sessions')->json('data.id');

    actingWithToken($this->user)->postJson("/api/v1/principle-sessions/{$id}/answers", ['index' => 1, 'answer' => 'x', 'duration_ms' => 10])->assertUnprocessable()
        ->assertJsonPath('message', 'Esta sessão mudou. Recarregue a página para continuar de onde parou.');
    actingWithToken($this->user)->postJson("/api/v1/principle-sessions/{$id}/answers", ['index' => 0, 'answer' => str_repeat('a', 5001), 'duration_ms' => 10])->assertUnprocessable()
        ->assertJsonPath('errors.answer.0', 'A resposta pode ter no máximo 5000 caracteres.');

    $outsider = User::factory()->create(['access_token_id' => $this->other->id]);
    app('auth')->forgetGuards();
    actingWithToken($outsider)->getJson("/api/v1/principle-sessions/{$id}")->assertNotFound();
    actingWithToken($outsider)->postJson("/api/v1/principle-sessions/{$id}/finish")->assertNotFound();
    $attempt = PrincipleAttempt::factory()->create(['access_token_id' => $this->space->id, 'principle_session_id' => $id, 'self_rating' => null]);
    actingWithToken($outsider)->postJson("/api/v1/principle-attempts/{$attempt->id}/rating", ['rating' => 'good'])->assertNotFound();

    app('auth')->forgetGuards();
    actingWithToken($this->user)->postJson("/api/v1/principle-sessions/{$id}/finish")->assertOk()->assertJsonPath('message', 'Sessão encerrada.');
    actingWithToken($this->user)->getJson("/api/v1/principle-sessions/{$id}")->assertJsonPath('data.status', 'finished');
    actingWithToken($this->user)->getJson('/api/v1/principle-study')->assertJsonPath('data.open_session_id', null);
});

test('a deleted principle in the session comes back as a missing item', function () {
    $principle = Principle::factory()->create(['principle_topic_id' => $this->topic->id]);
    $id = actingWithToken($this->user)->postJson('/api/v1/principle-sessions')->json('data.id');
    $principle->delete();

    actingWithToken($this->user)->getJson("/api/v1/principle-sessions/{$id}")->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.item', null);
});
