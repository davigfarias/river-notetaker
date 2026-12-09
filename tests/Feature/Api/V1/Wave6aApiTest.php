<?php

use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\Citation;
use App\Models\Question;
use App\Models\ReferenceMaterial;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->otherSpace = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->work = ReferenceMaterial::factory()->create([
        'access_token_id' => $this->space->id, 'title' => 'Institutas', 'type' => 'book-open', 'book_format' => 'physical', 'page_count' => 300,
    ]);
});

test('work page brings fields, reading, citations as html and chapters with questions', function () {
    Citation::factory()->create(['reference_material_id' => $this->work->id, 'access_token_id' => $this->space->id, 'quote_text' => 'A fé é **firme**']);
    $chapter = Chapter::factory()->create(['reference_material_id' => $this->work->id, 'title' => 'Da fé']);
    Question::factory()->create(['chapter_id' => $chapter->id, 'prompt' => 'O que é fé?']);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->work->id}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Institutas')
        ->assertJsonPath('data.reading.end_page', 300)
        ->assertJsonPath('data.citations.0.quote_html', "<p>A fé é <strong>firme</strong></p>\n")
        ->assertJsonPath('data.chapters.0.questions.0.prompt', 'O que é fé?')
        ->assertJsonPath('data.counts.chapters', 1);
});

test('editing the work validates like the creation and keeps the owner', function () {
    actingWithToken($this->user)->patchJson("/api/v1/reference-materials/{$this->work->id}", ['title' => 'Institutas II', 'type' => 'book-open', 'book_format' => 'physical', 'page_count' => 500])
        ->assertOk()->assertJsonPath('data.title', 'Institutas II')->assertJsonPath('message', 'Obra atualizada com sucesso.');

    actingWithToken($this->user)->patchJson("/api/v1/reference-materials/{$this->work->id}", ['title' => 'X', 'type' => 'book-open', 'book_format' => 'physical'])
        ->assertUnprocessable()->assertJsonValidationErrors(['title', 'page_count']);
});

test('reading progress keeps the page in range and read fills the dates', function () {
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->work->id}/reading", ['status' => 'reading', 'current_page' => 9999])
        ->assertOk()->assertJsonPath('data.reading.current_page', 300)->assertJsonPath('data.reading.status_label', 'Lendo');

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->work->id}/reading", ['status' => 'read'])
        ->assertOk()->assertJsonPath('data.reading.percent', 100);
    expect($this->work->refresh()->reading_finished_at)->not->toBeNull();

    $video = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'type' => 'video-camera']);
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$video->id}/reading", ['status' => 'read'])
        ->assertUnprocessable()->assertJsonPath('errors.status.0', 'Só livros e artigos têm progresso de leitura.');
});

test('citations: create, edit, delete, validation in portuguese', function () {
    $id = actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/citations", ['quote_text' => 'Conhecimento firme', 'location' => 'p. 42'])
        ->assertCreated()->assertJsonPath('message', 'Citação registrada.')->json('data.id');
    expect(Citation::find($id)->access_token_id)->toBe($this->space->id);

    actingWithToken($this->user)->patchJson("/api/v1/citations/{$id}", ['quote_text' => 'Conhecimento firme', 'location' => 'p. 43', 'personal_note' => 'boa'])
        ->assertOk()->assertJsonPath('message', 'Citação atualizada.');
    expect(Citation::find($id)->location)->toBe('p. 43');

    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/citations", ['quote_text' => 'ab'])
        ->assertUnprocessable()->assertJsonPath('errors.quote_text.0', 'A citação precisa ter pelo menos 3 caracteres.');

    actingWithToken($this->user)->deleteJson("/api/v1/citations/{$id}")->assertNoContent();
    expect(Citation::find($id))->toBeNull();
});

test('chapters and questions: create, edit, cloze blanks, move, delete', function () {
    $chapterId = actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/chapters", ['title' => 'Da fé'])->assertCreated()->json('data.id');
    actingWithToken($this->user)->patchJson("/api/v1/chapters/{$chapterId}", ['title' => 'Da fé salvadora'])->assertOk();

    $first = actingWithToken($this->user)->postJson("/api/v1/chapters/{$chapterId}/questions", ['prompt' => 'P1', 'reference_answer' => 'A fé repousa na promessa gratuita de Deus', 'is_cloze' => true])
        ->assertCreated()->json('data.id');
    $second = actingWithToken($this->user)->postJson("/api/v1/chapters/{$chapterId}/questions", ['prompt' => 'P2', 'reference_answer' => 'R2'])->json('data.id');
    expect(Question::find($first)->cloze_blank_indices)->not->toBeEmpty();

    actingWithToken($this->user)->putJson("/api/v1/questions/{$second}/position", ['position' => 0])->assertNoContent();
    expect(Question::find($second)->position)->toBe(0)->and(Question::find($first)->position)->toBe(1);
    actingWithToken($this->user)->putJson("/api/v1/questions/{$second}/position", ['position' => 5])->assertUnprocessable();

    actingWithToken($this->user)->patchJson("/api/v1/questions/{$first}", ['prompt' => 'P1', 'reference_answer' => 'R1', 'is_cloze' => false])->assertOk();
    expect(Question::find($first)->cloze_blank_indices)->toBeNull();

    actingWithToken($this->user)->postJson("/api/v1/chapters/{$chapterId}/questions", [])
        ->assertUnprocessable()->assertJsonPath('errors.prompt.0', 'Escreva a pergunta.');

    actingWithToken($this->user)->deleteJson("/api/v1/questions/{$first}")->assertNoContent();
    actingWithToken($this->user)->deleteJson("/api/v1/chapters/{$chapterId}")->assertNoContent();
    expect(Chapter::find($chapterId))->toBeNull()->and(Question::find($second))->toBeNull();
});

test('export of citations: none yet answers 422, with citations starts', function () {
    Queue::fake();

    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/exports", ['format' => 'pdf'])
        ->assertUnprocessable()->assertJsonPath('message', 'Esta obra ainda não tem citações para exportar.');

    Citation::factory()->create(['reference_material_id' => $this->work->id, 'access_token_id' => $this->space->id]);
    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/exports", ['format' => 'pdf'])->assertCreated();
    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->work->id}/exports", ['format' => 'exe'])->assertUnprocessable();
});

test('work, citation, chapter and question of another space answer 404', function () {
    $theirs = ReferenceMaterial::factory()->create(['access_token_id' => $this->otherSpace->id]);
    $citation = Citation::factory()->create(['reference_material_id' => $theirs->id, 'access_token_id' => $this->otherSpace->id]);
    $chapter = Chapter::factory()->create(['reference_material_id' => $theirs->id]);
    $question = Question::factory()->create(['chapter_id' => $chapter->id]);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->patchJson("/api/v1/reference-materials/{$theirs->id}", ['title' => 'Hack', 'type' => 'film'])->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$theirs->id}/citations", ['quote_text' => 'invadido'])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/citations/{$citation->id}")->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/chapters/{$chapter->id}")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/chapters/{$chapter->id}/questions", ['prompt' => 'x', 'reference_answer' => 'y'])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/questions/{$question->id}")->assertNotFound();
    expect(Citation::find($citation->id))->not->toBeNull()->and(Question::find($question->id))->not->toBeNull();
});
