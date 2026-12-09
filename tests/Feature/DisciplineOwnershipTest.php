<?php

use App\Models\AccessToken;
use App\Models\Disciplines;

test('the discipline pages of another data space answer 404', function (string $routeName) {
    $mine = AccessToken::factory()->create();
    $theirs = Disciplines::factory()->create(['access_token_id' => AccessToken::factory()->create()->id]);

    $this->withSession(['access_token_id' => $mine->id])
        ->get(route($routeName, $theirs->slug))
        ->assertNotFound();
})->with(['disciplinas.show', 'disciplinas.mapa-conceitos', 'notas.criar']);
