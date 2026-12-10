<?php

use App\Enums\NoteType;
use App\Models\AccessToken;
use App\Models\Disciplines;
use App\Models\NoteComment;
use App\Models\Notes;
use App\Models\Principle;
use App\Models\PrincipleNoteLink;
use App\Models\User;
use App\Support\NoteMarkdown;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->discipline = Disciplines::factory()->create(['access_token_id' => $this->space->id]);
    $this->note = Notes::factory()->create([
        'access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id,
        'summary' => "A graça precede a fé.\n\n```mermaid\nflowchart TD\n  A[A graça precede a fé.]\n```", 'impressions' => null,
    ]);
    $this->principle = Principle::factory()->create(['title' => 'Graça antes de tudo']);
    $this->principle->principleTopic()->update(['access_token_id' => $this->space->id]);
    $this->discipline->principleTopics()->attach($this->principle->principle_topic_id);
});

test('principle linked to a snippet shows marked in the html and can be unlinked', function () {
    actingWithToken($this->user)->getJson("/api/v1/notes/{$this->note->id}/linkable-principles")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Graça antes de tudo');

    $link = actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/principle-links", ['principle_id' => $this->principle->id, 'field' => 'summary', 'snippet' => 'A graça precede'])
        ->assertCreated()->json('data.id');

    actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/principle-links", ['principle_id' => $this->principle->id, 'field' => 'summary', 'snippet' => 'A graça precede'])
        ->assertUnprocessable()->assertJsonPath('errors.snippet.0', 'Esse trecho já está ligado a esse princípio.');

    $html = actingWithToken($this->user)->getJson("/api/v1/notes/{$this->note->id}")
        ->assertOk()
        ->assertJsonPath('data.principle_links.0.principle_title', 'Graça antes de tudo')
        ->json('data.summary.html');

    // One mark in the text, none inside the mermaid source.
    expect(substr_count($html, "data-link-id=\"{$link}\""))->toBe(1);

    actingWithToken($this->user)->getJson("/api/v1/principles/{$this->principle->id}")->assertOk()->assertJsonPath('data.title', 'Graça antes de tudo');

    actingWithToken($this->user)->deleteJson("/api/v1/principle-links/{$link}")->assertOk();
    expect(PrincipleNoteLink::query()->count())->toBe(0);
});

test('links only principles of the discipline topics, in a known text', function () {
    $other = Principle::factory()->create();

    actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/principle-links", ['principle_id' => $other->id, 'field' => 'summary', 'snippet' => 'graça'])
        ->assertUnprocessable()->assertJsonValidationErrors(['principle_id']);

    actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/principle-links", ['principle_id' => $this->principle->id, 'field' => 'title', 'snippet' => str_repeat('a', 1001)])
        ->assertUnprocessable()->assertJsonValidationErrors(['field', 'snippet']);
});

test('comments on a snippet are created, edited and removed', function () {
    $comment = actingWithToken($this->user)->postJson("/api/v1/notes/{$this->note->id}/comments", ['field' => 'summary', 'snippet' => 'precede a fé', 'body' => 'Ordo salutis.'])
        ->assertCreated()->json('data.id');

    expect(actingWithToken($this->user)->getJson("/api/v1/notes/{$this->note->id}")->json('data.summary.html'))->toContain("data-comment-id=\"{$comment}\"");

    actingWithToken($this->user)->patchJson("/api/v1/comments/{$comment}", ['body' => ''])->assertUnprocessable()->assertJsonPath('errors.body.0', 'Escreva o comentário.');
    actingWithToken($this->user)->patchJson("/api/v1/comments/{$comment}", ['body' => 'Ordem da salvação.'])->assertOk();
    expect(NoteComment::query()->value('body'))->toBe('Ordem da salvação.');

    actingWithToken($this->user)->deleteJson("/api/v1/comments/{$comment}")->assertOk();
    expect(NoteComment::query()->count())->toBe(0);
});

test('mind map note saves a tree that the export reads', function () {
    $map = Notes::factory()->create(['access_token_id' => $this->space->id, 'discipline_id' => $this->discipline->id, 'type' => NoteType::MindMap, 'title' => 'Mapa da carta']);

    actingWithToken($this->user)->getJson("/api/v1/notes/{$map->id}/mind-map")->assertOk()->assertJsonPath('data.nodes', [['id' => 'raiz', 'text' => 'Mapa da carta']]);

    actingWithToken($this->user)->putJson("/api/v1/notes/{$map->id}/mind-map", ['nodes' => [['id' => 'raiz', 'text' => 'Romanos', 'children' => [['id' => 'a1', 'text' => 'Justificação']]]]])
        ->assertOk()->assertJsonPath('data.count', 2);

    actingWithToken($this->user)->getJson("/api/v1/notes/{$map->id}/mind-map")->assertJsonPath('data.nodes.0.children.0.text', 'Justificação');
    expect(NoteMarkdown::from($map->refresh()))->toContain("- Romanos\n- Justificação");

    actingWithToken($this->user)->getJson("/api/v1/notes/{$this->note->id}/mind-map")->assertStatus(422);
});

test('another data space gets 404 on links, comments and the map', function () {
    $stranger = User::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);
    $link = PrincipleNoteLink::create(['principle_id' => $this->principle->id, 'note_id' => $this->note->id, 'field' => 'summary', 'snippet' => 'graça']);
    $comment = NoteComment::create(['note_id' => $this->note->id, 'field' => 'summary', 'snippet' => 'graça', 'body' => 'Meu.']);

    actingWithToken($stranger)->getJson("/api/v1/notes/{$this->note->id}/linkable-principles")->assertNotFound();
    actingWithToken($stranger)->postJson("/api/v1/notes/{$this->note->id}/principle-links", ['principle_id' => $this->principle->id, 'field' => 'summary', 'snippet' => 'fé'])->assertNotFound();
    actingWithToken($stranger)->deleteJson("/api/v1/principle-links/{$link->id}")->assertNotFound();
    actingWithToken($stranger)->postJson("/api/v1/notes/{$this->note->id}/comments", ['field' => 'summary', 'snippet' => 'fé', 'body' => 'Invasão.'])->assertNotFound();
    actingWithToken($stranger)->patchJson("/api/v1/comments/{$comment->id}", ['body' => 'Invasão.'])->assertNotFound();
    actingWithToken($stranger)->deleteJson("/api/v1/comments/{$comment->id}")->assertNotFound();
    actingWithToken($stranger)->getJson("/api/v1/notes/{$this->note->id}/mind-map")->assertNotFound();

    expect(PrincipleNoteLink::query()->count())->toBe(1)->and($comment->refresh()->body)->toBe('Meu.');
});
