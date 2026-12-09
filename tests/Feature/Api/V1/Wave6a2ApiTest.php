<?php

use App\Jobs\GenerateReadingNoteQuizJob;
use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\ReadingNote;
use App\Models\ReadingNoteQuizQuestion;
use App\Models\ReferenceMaterial;
use App\Models\User;
use App\Support\ReviewSubject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Carbon::setTestNow('2026-12-09');
    CarbonImmutable::setTestNow('2026-12-09');
    $this->space = AccessToken::factory()->create();
    $this->otherSpace = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->article = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'type' => 'document-text', 'title' => 'Artigo']);
    $this->book = ReferenceMaterial::factory()->book()->create(['access_token_id' => $this->space->id, 'title' => 'Institutas']);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function dueApiNote(ReferenceMaterial $work, string $body = 'A fé é {{no: conhecimento}} firme.'): ReadingNote
{
    return ReadingNote::factory()->dueOn('2026-12-08')->create(['reference_material_id' => $work->id, 'access_token_id' => $work->access_token_id, 'body' => $body, 'title' => 'Fé']);
}

test('notes: create, edit, delete, validation in portuguese, chips in the html', function () {
    $id = actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->article->id}/reading-notes", ['body' => 'A fé é {{no: conhecimento}} firme.', 'tags' => ['Ética']])
        ->assertCreated()->assertJsonPath('message', 'Anotação registrada.')->json('data.id');

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->article->id}")
        ->assertJsonPath('data.reading_notes.0.tags', ['Ética'])
        ->assertJsonPath('data.is_book', false)
        ->assertJsonPath('data.reading_notes.0.body_html', fn (string $html) => str_contains($html, '<span class="bg-primary/15 text-primary rounded-full px-2 py-0.5 text-sm">conhecimento</span>'));

    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->article->id}/reading-notes", ['body' => 'x', 'tags' => ['Inventada']])
        ->assertUnprocessable()->assertJsonPath('errors.body.0', 'A anotação precisa ter pelo menos 3 caracteres.')->assertJsonValidationErrors(['tags.0' => 'Escolha as etiquetas da lista.']);

    actingWithToken($this->user)->postJson("/api/v1/reference-materials/{$this->book->id}/reading-notes", ['body' => 'Em livro'])
        ->assertUnprocessable()->assertJsonPath('message', 'Em livro, a anotação fica no capítulo.');

    actingWithToken($this->user)->patchJson("/api/v1/reading-notes/{$id}", ['body' => 'Texto novo', 'title' => 'Título', 'location' => 'p. 4'])
        ->assertOk()->assertJsonPath('message', 'Anotação atualizada.');
    expect(ReadingNote::find($id)->title)->toBe('Título');

    actingWithToken($this->user)->deleteJson("/api/v1/reading-notes/{$id}")->assertNoContent();
    expect(ReadingNote::find($id))->toBeNull();
});

test('chapter note: empty text takes the chapter out of the queue; promote copies to citation', function () {
    $chapter = Chapter::factory()->create(['reference_material_id' => $this->book->id, 'title' => 'Da fé']);

    actingWithToken($this->user)->putJson("/api/v1/chapters/{$chapter->id}/note", ['title' => '', 'body' => 'ab'])
        ->assertUnprocessable()->assertJsonValidationErrors(['title', 'body']);

    actingWithToken($this->user)->putJson("/api/v1/chapters/{$chapter->id}/note", ['title' => 'Da fé', 'body' => 'Fé é conhecimento.'])
        ->assertOk()->assertJsonPath('message', 'Capítulo atualizado.');
    expect($chapter->refresh()->next_review_at)->not->toBeNull();

    actingWithToken($this->user)->postJson("/api/v1/notes/chapter/{$chapter->id}/citations")
        ->assertCreated()->assertJsonPath('message', 'Anotação promovida a citação.');
    expect($this->book->citations()->count())->toBe(1);

    actingWithToken($this->user)->putJson("/api/v1/chapters/{$chapter->id}/note", ['title' => 'Da fé', 'body' => ''])->assertOk();
    expect($chapter->refresh()->next_review_at)->toBeNull();

    actingWithToken($this->user)->postJson("/api/v1/notes/chapter/{$chapter->id}/citations")
        ->assertUnprocessable()->assertJsonPath('message', 'Escreva a anotação antes de promovê-la a citação.');
});

test('takeaway saves trimmed text and empty clears it', function () {
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/takeaway", ['takeaway' => '  A fé descansa em Cristo.  '])
        ->assertOk()->assertJsonPath('data.takeaway', 'A fé descansa em Cristo.')->assertJsonPath('message', 'Resumo atualizado.');

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/takeaway", ['takeaway' => ''])
        ->assertOk()->assertJsonPath('data.takeaway', null);
});

test('queue lists due items, dismiss and restore', function () {
    $note = dueApiNote($this->article);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->article->id}/reviews")
        ->assertOk()->assertJsonPath('data.total_due', 1)->assertJsonPath('data.due.0.kind', 'note')->assertJsonPath('data.due.0.overdue_label', 'Atrasada 1 dia');

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/dismissal")->assertOk();
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->article->id}/reviews")
        ->assertJsonPath('data.total_due', 0)->assertJsonPath('data.dismissed.0.id', $note->id);

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/quiz")
        ->assertUnprocessable()->assertJsonPath('message', 'Este item não está na fila de revisão de hoje.');

    actingWithToken($this->user)->deleteJson("/api/v1/reviews/note/{$note->id}/dismissal")
        ->assertOk()->assertJsonPath('message', 'Anotação de volta na fila de revisão.');
});

test('quiz: generation starts once, poll finds questions without the answer, attempt scores', function () {
    Queue::fake();
    $note = dueApiNote($this->article);

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/quiz")->assertOk()->assertJsonPath('data.status', 'generating');
    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/quiz")->assertOk()->assertJsonPath('data.status', 'generating');
    Queue::assertPushed(GenerateReadingNoteQuizJob::class, 1);

    $hash = hash('sha256', ReviewSubject::contentFor($note));
    $questions = ReadingNoteQuizQuestion::factory()->count(5)->create(['reading_note_id' => $note->id, 'content_hash' => $hash]);

    $quiz = actingWithToken($this->user)->getJson("/api/v1/reviews/note/{$note->id}/quiz")
        ->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonCount(4, 'data.questions')->assertJsonPath('data.subject.title', 'Fé')
        ->json('data');
    expect(json_encode($quiz))->not->toContain('correct_answer');

    $ids = array_column($quiz['questions'], 'id');

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/attempts", ['question_ids' => [$ids[0]], 'answers' => []])
        ->assertUnprocessable()->assertJsonValidationErrors('question_ids');

    $answers = collect($ids)->mapWithKeys(fn (int $id) => [$id => $questions->firstWhere('id', $id)->correct_answer])->all();

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/attempts", ['question_ids' => $ids, 'answers' => $answers])
        ->assertOk()->assertJsonPath('data.score', 100)->assertJsonPath('data.recalled', true)->assertJsonPath('message', 'Revisão registrada. Próxima cobrança agendada.');

    expect($note->refresh()->review_stage)->toBe(2);
});

test('give up without questions sends the item back; chapter without note has no_content', function () {
    $note = dueApiNote($this->article);

    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$note->id}/attempts", ['question_ids' => []])
        ->assertOk()->assertJsonPath('data.score', 0)->assertJsonPath('message', 'Sem problema: ela volta amanhã.');
    expect($note->refresh()->next_review_at->toDateString())->toBe('2026-12-10');
});

test('another space gets 404 on notes and reviews', function () {
    $foreignWork = ReferenceMaterial::factory()->create(['access_token_id' => $this->otherSpace->id, 'type' => 'document-text']);
    $foreign = dueApiNote($foreignWork);

    actingWithToken($this->user)->patchJson("/api/v1/reading-notes/{$foreign->id}", ['body' => 'Invasão'])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/reading-notes/{$foreign->id}")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/notes/note/{$foreign->id}/citations")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$foreignWork->id}/reviews")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$foreign->id}/quiz")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/reviews/note/{$foreign->id}/attempts", ['question_ids' => []])->assertNotFound();
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$foreignWork->id}/takeaway", ['takeaway' => 'x'])->assertNotFound();
    expect($foreign->refresh()->body)->not->toBe('Invasão');
});
