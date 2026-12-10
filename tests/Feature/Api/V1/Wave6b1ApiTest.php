<?php

use App\Models\AccessToken;
use App\Models\Concepts;
use App\Models\Disciplines;
use App\Models\Notes;
use App\Models\PastoralAdvices;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->discipline = Disciplines::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Teologia Sistemática']);
});

test('discipline header and notes list, filtered by the search', function () {
    Notes::factory()->create(['access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'title' => 'Aula 1', 'summary' => 'A doutrina da graça.', 'tags' => ['Ética']]);
    Notes::factory()->create(['access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'title' => 'Aula 2', 'summary' => 'Providência.', 'impressions' => null, 'life_experiences' => null, 'tags' => []]);

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$this->discipline->id}")
        ->assertOk()->assertJsonPath('data.title', 'Teologia Sistemática')->assertJsonPath('data.principle_topics', []);

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$this->discipline->id}/notes")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.title', 'Aula 1');

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$this->discipline->id}/notes?q=graça")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Aula 1');

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$this->discipline->id}/notes?q=100%")
        ->assertOk()->assertJsonCount(0, 'data');

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$this->discipline->id}/notes?q=".str_repeat('a', 101))
        ->assertUnprocessable()->assertJsonPath('errors.q.0', 'A busca pode ter no máximo 100 caracteres.');
});

test('note detail brings texts as markdown and html, concepts, advices and the markdown file', function () {
    $note = Notes::factory()->create([
        'access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'title' => 'Da fé',
        'summary' => "## Tópico\n\nA {{no: fé}} salva.\n\n## Outro\n\nTexto.", 'impressions' => null, 'life_experiences' => null,
    ]);
    Concepts::create(['note_id' => $note->id, 'term' => 'Graça comum', 'definition' => 'Favor de Deus a todos.']);
    PastoralAdvices::create(['access_token_id' => $this->space->id, 'note_id' => $note->id, 'category' => 'Luto', 'advice' => 'Ouvir antes de falar.']);

    actingWithToken($this->user)->getJson("/api/v1/notes/{$note->id}")
        ->assertOk()
        ->assertJsonPath('data.summary.markdown', "## Tópico\n\nA {{no: fé}} salva.\n\n## Outro\n\nTexto.")
        ->assertJsonPath('data.summary.toc.0.text', 'Tópico')
        ->assertJsonPath('data.impressions', ['markdown' => null, 'html' => null, 'toc' => []])
        ->assertJsonPath('data.concepts.0.term', 'Graça comum')
        ->assertJsonPath('data.pastoral_advices.0.category', 'Luto')
        ->assertJsonPath('data.is_mind_map', false);

    expect(actingWithToken($this->user)->getJson("/api/v1/notes/{$note->id}")->json('data.summary.html'))
        ->toContain('fé')->not->toContain('{{no:');

    actingWithToken($this->user)->getJson("/api/v1/notes/{$note->id}/markdown")
        ->assertOk()->assertJsonPath('data.filename', 'da-fe.md')
        ->assertJsonPath('data.markdown', fn (string $markdown) => str_starts_with($markdown, '# Da fé') && str_contains($markdown, '**Graça comum**'));
});

test('another space gets 404 on discipline, notes and note', function () {
    $other = AccessToken::factory()->create();
    $foreign = Disciplines::factory()->create(['access_token_id' => $other->id]);
    $note = Notes::factory()->create(['access_token_id' => $other->id, 'discipline_id' => $foreign->id]);

    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$foreign->id}")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/disciplines/{$foreign->id}/notes")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/notes/{$note->id}")->assertNotFound();
    actingWithToken($this->user)->getJson("/api/v1/notes/{$note->id}/markdown")->assertNotFound();
});
