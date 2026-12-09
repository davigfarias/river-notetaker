<?php

use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\Question;
use App\Models\QuestionAttempt;
use App\Models\ReferenceMaterial;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->work = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Institutas']);
    $this->chapter = Chapter::factory()->create(['reference_material_id' => $this->work->id, 'title' => 'Da fé']);
});

test('review lists the questions of the chapter with the answers', function () {
    Question::factory()->create(['chapter_id' => $this->chapter->id, 'prompt' => 'O que é fé?', 'reference_answer' => 'Conhecimento firme', 'position' => 1]);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}/chapters/{$this->chapter->id}/questions")
        ->assertOk()
        ->assertJsonPath('data.0.prompt', 'O que é fé?')
        ->assertJsonPath('data.0.reference_answer', 'Conhecimento firme')
        ->assertJsonPath('meta.reference_material.title', 'Institutas')
        ->assertJsonPath('meta.chapter.title', 'Da fé');
});

test('results show the latest attempt of this space with score and word diff', function () {
    $question = Question::factory()->create(['chapter_id' => $this->chapter->id, 'reference_answer' => 'conhecimento firme e certo']);
    QuestionAttempt::factory()->create(['question_id' => $question->id, 'access_token_id' => $this->space->id, 'answer_text' => 'conhecimento errado', 'score' => 40]);
    QuestionAttempt::factory()->create(['question_id' => $question->id, 'access_token_id' => AccessToken::factory()->create()->id, 'score' => 99]);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}/chapters/{$this->chapter->id}/results")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.score', 40)
        ->assertJsonPath('data.0.answer_segments.0', ['matched' => true, 'text' => 'conhecimento'])
        ->assertJsonPath('data.0.cloze_segments', null)
        ->assertJsonPath('meta.average_score', 40);
});

test('results are empty when nothing was answered', function () {
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}/chapters/{$this->chapter->id}/results")
        ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.question_count', 0);
});

test('chapter of another space, or under the wrong work, answers 404', function () {
    $theirs = Chapter::factory()->create(['reference_material_id' => ReferenceMaterial::factory()->create(['access_token_id' => AccessToken::factory()->create()->id])->id]);
    $otherWork = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id]);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$theirs->reference_material_id}/chapters/{$theirs->id}/questions")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$theirs->reference_material_id}/chapters/{$theirs->id}/results")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$otherWork->id}/chapters/{$this->chapter->id}/questions")->assertNotFound();
});
