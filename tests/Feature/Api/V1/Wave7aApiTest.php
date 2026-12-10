<?php

use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\Citation;
use App\Models\Export;
use App\Models\Question;
use App\Models\QuestionAttempt;
use App\Models\ReferenceMaterial;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->work = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Institutas da religião']);
    $this->chapter = Chapter::factory()->create(['reference_material_id' => $this->work->id]);
});

test('study sends the questions without the answer key and cloze blanks hidden', function () {
    Question::factory()->create(['chapter_id' => $this->chapter->id, 'prompt' => 'O que é fé?', 'reference_answer' => 'Conhecimento firme', 'keywords' => 'conhecimento, firme', 'position' => 1]);
    Question::factory()->create(['chapter_id' => $this->chapter->id, 'prompt' => 'Complete', 'reference_answer' => 'A fé salva', 'is_cloze' => true, 'cloze_blank_indices' => [1], 'position' => 2]);

    $response = actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}/chapters/{$this->chapter->id}/study")
        ->assertOk()
        ->assertJsonPath('data.0.keywords', ['conhecimento', 'firme'])
        ->assertJsonPath('data.0.cloze', null)
        ->assertJsonPath('data.1.cloze', [['text' => 'A'], ['text' => ' '], ['blank' => 1], ['text' => ' '], ['text' => 'salva']]);

    expect($response->getContent())->not->toContain('Conhecimento firme')->not->toContain('fé salva');
});

test('attempts save text, cloze and skipped answers; other spaces get 404', function () {
    $text = Question::factory()->create(['chapter_id' => $this->chapter->id, 'reference_answer' => 'conhecimento firme']);
    $cloze = Question::factory()->create(['chapter_id' => $this->chapter->id, 'reference_answer' => 'A fé salva', 'is_cloze' => true, 'cloze_blank_indices' => [1]]);

    actingWithToken($this->user)->postJson("/api/v1/questions/{$text->id}/attempts", [])
        ->assertUnprocessable()->assertJsonPath('errors.answer.0', 'Escreva sua resposta ou clique em Pular por agora.');
    actingWithToken($this->user)->postJson("/api/v1/questions/{$text->id}/attempts", ['answer' => 'conhecimento firme'])->assertCreated();
    actingWithToken($this->user)->postJson("/api/v1/questions/{$cloze->id}/attempts", ['blanks' => ['1' => 'fé']])->assertCreated();
    actingWithToken($this->user)->postJson("/api/v1/questions/{$text->id}/attempts", ['skipped' => true])->assertCreated();

    expect(QuestionAttempt::query()->where('question_id', $cloze->id)->value('score'))->toBe(100)
        ->and(QuestionAttempt::query()->where('question_id', $text->id)->where('skipped', true)->count())->toBe(1);

    $theirs = Question::factory()->create();
    actingWithToken($this->user)->postJson("/api/v1/questions/{$theirs->id}/attempts", ['answer' => 'x'])->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}/chapters/{$theirs->chapter_id}/study")->assertNotFound();
});

test('search finds works and citations of this space only, and exports the citations', function () {
    Queue::fake();
    Citation::factory()->create(['reference_material_id' => $this->work->id, 'access_token_id' => $this->space->id, 'quote_text' => 'A fé é conhecimento firme da vontade de Deus.']);
    Citation::factory()->create(['access_token_id' => AccessToken::factory()->create()->id, 'quote_text' => 'Outra fé alheia conhecimento firme.']);

    actingWithToken($this->user)->getJson('/api/v1/reference-search/works?q=Institutas')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Institutas da religião');

    actingWithToken($this->user)->getJson('/api/v1/reference-search/citations?q=conhecimento')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.work.title', 'Institutas da religião');

    actingWithToken($this->user)->getJson('/api/v1/reference-search/citations')
        ->assertUnprocessable()->assertJsonPath('errors.q.0', 'Digite o que procurar.');

    actingWithToken($this->user)->postJson('/api/v1/reference-search/exports', ['q' => 'conhecimento', 'format' => 'pdf'])->assertCreated();
    expect(Export::query()->where('access_token_id', $this->space->id)->value('search_query'))->toBe('conhecimento');
});
