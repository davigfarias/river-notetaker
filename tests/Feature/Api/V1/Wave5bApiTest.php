<?php

use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\Planner;
use App\Models\PlannerItem;
use App\Models\ReferenceGroup;
use App\Models\ReferenceMaterial;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->otherSpace = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
});

test('reference materials: own only, filters by text, type and group', function () {
    $group = ReferenceGroup::factory()->create(['access_token_id' => $this->space->id]);
    $book = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Institutas', 'author' => 'Calvino', 'type' => 'book-open']);
    ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Sermão', 'type' => 'video-camera']);
    ReferenceMaterial::factory()->create(['access_token_id' => $this->otherSpace->id, 'title' => 'Institutas alheias']);
    $group->materials()->attach($book->id);

    actingWithToken($this->user)->getJson('/api/v1/reference-materials')->assertOk()->assertJsonCount(2, 'data');
    actingWithToken($this->user)->getJson('/api/v1/reference-materials?filter=calv')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Institutas');
    actingWithToken($this->user)->getJson('/api/v1/reference-materials?type=video-camera')->assertJsonCount(1, 'data')->assertJsonPath('data.0.type_label', 'Vídeo');
    actingWithToken($this->user)->getJson("/api/v1/reference-materials?group_id={$group->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.group_ids', [$group->id]);
});

test('creating a digital book computes the pages; physical book requires the total', function () {
    actingWithToken($this->user)->postJson('/api/v1/reference-materials', [
        'title' => 'Kindle', 'type' => 'book-open', 'book_format' => 'kindle', 'reader_start_page' => 10, 'reader_end_page' => 109,
    ])->assertCreated()->assertJsonPath('data.reading.pages_total', 100);

    expect(ReferenceMaterial::where('title', 'Kindle')->value('access_token_id'))->toBe($this->space->id);

    actingWithToken($this->user)->postJson('/api/v1/reference-materials', ['title' => 'Físico', 'type' => 'book-open', 'book_format' => 'physical'])
        ->assertUnprocessable()->assertJsonPath('errors.page_count.0', 'Informe o total de páginas do livro físico.');

    actingWithToken($this->user)->postJson('/api/v1/reference-materials', [
        'title' => 'X', 'type' => 'book-open', 'book_format' => 'kindle', 'reader_start_page' => 50, 'reader_end_page' => 10, 'url' => 'nada',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'O título precisa ter pelo menos 2 caracteres.')
        ->assertJsonPath('errors.reader_end_page.0', 'A página final precisa ser maior que a inicial.')
        ->assertJsonPath('errors.url.0', 'Digite um endereço completo, começando com https://');
});

test('reference groups: create, duplicate name, attach and detach idempotently, delete keeps works', function () {
    $book = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id]);

    $id = actingWithToken($this->user)->postJson('/api/v1/reference-groups', ['name' => 'Teologia'])->assertCreated()->json('data.id');
    actingWithToken($this->user)->postJson('/api/v1/reference-groups', ['name' => 'teologiá'])->assertUnprocessable()->assertJsonValidationErrors('name');

    actingWithToken($this->user)->putJson("/api/v1/reference-groups/{$id}/materials/{$book->id}")->assertNoContent();
    actingWithToken($this->user)->putJson("/api/v1/reference-groups/{$id}/materials/{$book->id}")->assertNoContent();
    expect(ReferenceGroup::find($id)->materials()->count())->toBe(1);

    actingWithToken($this->user)->deleteJson("/api/v1/reference-groups/{$id}/materials/{$book->id}")->assertNoContent();
    actingWithToken($this->user)->deleteJson("/api/v1/reference-groups/{$id}/materials/{$book->id}")->assertNoContent();
    expect(ReferenceGroup::find($id)->materials()->count())->toBe(0);

    actingWithToken($this->user)->getJson('/api/v1/reference-groups')->assertJsonPath('data.0.name', 'Teologia');
    actingWithToken($this->user)->deleteJson("/api/v1/reference-groups/{$id}")->assertNoContent();
    expect(ReferenceMaterial::find($book->id))->not->toBeNull();
});

test('reference groups and works of another space answer 404', function () {
    $theirGroup = ReferenceGroup::factory()->create(['access_token_id' => $this->otherSpace->id]);
    $myGroup = ReferenceGroup::factory()->create(['access_token_id' => $this->space->id]);
    $theirBook = ReferenceMaterial::factory()->create(['access_token_id' => $this->otherSpace->id]);

    actingWithToken($this->user)->deleteJson("/api/v1/reference-groups/{$theirGroup->id}")->assertNotFound();
    actingWithToken($this->user)->putJson("/api/v1/reference-groups/{$myGroup->id}/materials/{$theirBook->id}")->assertNotFound();
});

test('planner detail: show, update, library keys, add items, mark read, remove item, delete', function () {
    $planner = Planner::factory()->create(['access_token_id' => $this->space->id, 'name' => 'Graça']);
    $withChapters = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'A obra']);
    $chapter = Chapter::factory()->create(['reference_material_id' => $withChapters->id, 'title' => 'Capítulo 1']);
    $whole = ReferenceMaterial::factory()->create(['access_token_id' => $this->space->id, 'title' => 'B sem capítulos']);

    actingWithToken($this->user)->getJson("/api/v1/planners/{$planner->id}/library")
        ->assertOk()
        ->assertJsonPath('data.0.options.0', ['key' => "c{$chapter->id}", 'title' => 'Capítulo 1', 'in_planner' => false])
        ->assertJsonPath('data.1.options.0.key', "m{$whole->id}");

    actingWithToken($this->user)->postJson("/api/v1/planners/{$planner->id}/items", ['keys' => ["c{$chapter->id}", "m{$whole->id}"]])
        ->assertCreated()->assertJsonPath('message', '2 itens adicionados ao planner.');
    actingWithToken($this->user)->postJson("/api/v1/planners/{$planner->id}/items", ['keys' => ["c{$chapter->id}"]])
        ->assertUnprocessable()->assertJsonPath('message', 'Nada novo para adicionar: o que você marcou já está no planner.');

    $items = actingWithToken($this->user)->getJson("/api/v1/planners/{$planner->id}")
        ->assertOk()
        ->assertJsonPath('data.progress.total', 2)
        ->assertJsonPath('data.items.0.chapter_title', 'Capítulo 1')
        ->assertJsonPath('data.items.1.is_whole_work', true)
        ->json('data.items');

    actingWithToken($this->user)->patchJson("/api/v1/planner-items/{$items[0]['id']}", ['read' => true])->assertOk();
    actingWithToken($this->user)->patchJson("/api/v1/planner-items/{$items[0]['id']}", ['read' => true])->assertOk();
    expect(PlannerItem::find($items[0]['id'])->read_at)->not->toBeNull();

    actingWithToken($this->user)->patchJson("/api/v1/planners/{$planner->id}", ['name' => 'Graça e fé'])
        ->assertOk()->assertJsonPath('data.name', 'Graça e fé')->assertJsonPath('data.progress.read', 1);

    actingWithToken($this->user)->deleteJson("/api/v1/planner-items/{$items[1]['id']}")->assertNoContent();
    actingWithToken($this->user)->deleteJson("/api/v1/planners/{$planner->id}")->assertNoContent();
    expect(Planner::find($planner->id))->toBeNull()->and(ReferenceMaterial::find($whole->id))->not->toBeNull();
});

test('planners and items of another space answer 404', function () {
    $theirs = Planner::factory()->create(['access_token_id' => $this->otherSpace->id]);
    $theirItem = PlannerItem::factory()->create(['planner_id' => $theirs->id]);

    actingWithToken($this->user)->getJson("/api/v1/planners/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->postJson("/api/v1/planners/{$theirs->id}/items", ['keys' => ['m1']])->assertNotFound();
    actingWithToken($this->user)->patchJson("/api/v1/planner-items/{$theirItem->id}", ['read' => true])->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/planner-items/{$theirItem->id}")->assertNotFound();
    expect(PlannerItem::find($theirItem->id)->read_at)->toBeNull();
});

test('adding items requires at least one valid key', function () {
    $planner = Planner::factory()->create(['access_token_id' => $this->space->id]);

    actingWithToken($this->user)->postJson("/api/v1/planners/{$planner->id}/items", ['keys' => []])
        ->assertUnprocessable()->assertJsonPath('errors.keys.0', 'Marque pelo menos um capítulo ou obra para adicionar.');
    actingWithToken($this->user)->postJson("/api/v1/planners/{$planner->id}/items", ['keys' => ['x; drop']])
        ->assertUnprocessable()->assertJsonPath('errors', fn (array $errors) => isset($errors['keys.0']));
});
