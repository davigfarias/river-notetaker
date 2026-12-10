<?php

use App\Models\AccessToken;
use App\Models\Chapter;
use App\Models\ReferenceMapNode;
use App\Models\ReferenceMaterial;
use App\Models\ReferenceMindNode;
use App\Models\User;

beforeEach(function () {
    $this->space = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
    $this->book = ReferenceMaterial::factory()->book()->create(['access_token_id' => $this->space->id, 'title' => 'Institutas']);
});

test('empty map starts with the work as root and lists the concepts of the chapter notes', function () {
    Chapter::factory()->create(['reference_material_id' => $this->book->id, 'body' => 'A {{no: Fé}} e a {{no: graça}}.']);
    Chapter::factory()->create(['reference_material_id' => $this->book->id, 'body' => 'De novo a {{no: fé}}.']);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->book->id}/mind-map")
        ->assertOk()
        ->assertJsonPath('data.nodes', [['id' => 'raiz', 'text' => 'Institutas']])
        ->assertJsonPath('data.concepts', [['key' => 'fe', 'label' => 'Fé'], ['key' => 'graca', 'label' => 'graça']]);
});

test('saving replaces the tree and keeps order, nesting and collapse', function () {
    $tree = [['id' => 'r', 'text' => 'Institutas', 'children' => [
        ['id' => 'a', 'text' => '  Fé  ', 'collapsed' => true, 'children' => [['id' => 'a1', 'text' => 'Conhecimento']]],
        ['id' => 'b', 'text' => 'Graça'],
    ]]];

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => $tree])
        ->assertOk()->assertJsonPath('data.count', 4)->assertJsonPath('message', 'Mapa salvo.');

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$this->book->id}/mind-map")
        ->assertJsonPath('data.nodes.0.children.0.text', 'Fé')
        ->assertJsonPath('data.nodes.0.children.0.collapsed', true)
        ->assertJsonPath('data.nodes.0.children.0.children.0.id', 'a1')
        ->assertJsonPath('data.nodes.0.children.1.text', 'Graça');

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => [['id' => 'r', 'text' => 'Só a raiz']]])->assertOk();
    expect(ReferenceMindNode::count())->toBe(1);
});

test('invalid trees are refused in portuguese and nothing changes', function () {
    ReferenceMindNode::create(['reference_material_id' => $this->book->id, 'client_key' => 'x', 'text' => 'Antigo']);

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => [['id' => 'a', 'text' => 'A'], ['id' => 'a', 'text' => 'B']]])
        ->assertUnprocessable()->assertJsonPath('errors.nodes.0', 'Dois tópicos vieram com a mesma identificação. Recarregue a página.');

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => [['text' => 'sem id']]])
        ->assertUnprocessable()->assertJsonValidationErrors('nodes');

    $deep = ['id' => 'n21', 'text' => 'fundo'];
    for ($i = 20; $i >= 1; $i--) {
        $deep = ['id' => "n{$i}", 'text' => "nível {$i}", 'children' => [$deep]];
    }
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => [$deep]])
        ->assertUnprocessable()->assertJsonPath('errors.nodes.0', 'O mapa tem níveis demais. O limite é 20 níveis.');

    $many = array_map(fn (int $i) => ['id' => "k{$i}", 'text' => "t{$i}"], range(1, 501));
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => $many])
        ->assertUnprocessable()->assertJsonPath('errors.nodes.0', 'O mapa passou de 500 tópicos. Divida em mapas menores.');

    expect(ReferenceMindNode::sole()->text)->toBe('Antigo');
});

test('the old concept map is untouched and another space gets 404', function () {
    ReferenceMapNode::create(['reference_material_id' => $this->book->id, 'key' => 'fe', 'label' => 'Fé']);
    $foreign = ReferenceMaterial::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);

    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$this->book->id}/mind-map", ['nodes' => [['id' => 'r', 'text' => 'Raiz']]])->assertOk();
    expect(ReferenceMapNode::count())->toBe(1);

    actingWithToken($this->user)->getJson("/api/v1/reference-materials/{$foreign->id}/mind-map")->assertNotFound();
    actingWithToken($this->user)->putJson("/api/v1/reference-materials/{$foreign->id}/mind-map", ['nodes' => []])->assertNotFound();
});
