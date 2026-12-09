<?php

use App\Actions\ObserveCategory;
use App\Models\AccessToken;
use App\Models\PastoralAdvices;

beforeEach(function () {
    $this->token = AccessToken::factory()->create();
});

test('observeCategory returns existing categories matching a prefix, case-insensitively', function () {
    PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => 'Casamento', 'advice' => 'Conselho.']);
    PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => 'Casos difíceis', 'advice' => 'Conselho.']);
    PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => 'Ansiedade', 'advice' => 'Conselho.']);

    $check = app(ObserveCategory::class)->handle($this->token->id, 'cas');

    expect($check->success)->toBeTrue();
    expect($check->data->all())->toBe(['Casamento', 'Casos difíceis']);
});

test('observeCategory returns distinct categories only', function () {
    PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => 'Casamento', 'advice' => 'Primeiro.']);
    PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => 'casamento', 'advice' => 'Segundo.']);

    $check = app(ObserveCategory::class)->handle($this->token->id, 'casa');

    expect($check->data->all())->toBe(['Casamento']);
});

test('observeCategory respects the limit', function () {
    foreach (range(1, 3) as $index) {
        PastoralAdvices::create(['access_token_id' => $this->token->id, 'category' => "Tema {$index}", 'advice' => 'Conselho.']);
    }

    $check = app(ObserveCategory::class)->handle($this->token->id, 'tema', limit: 2);

    expect($check->data)->toHaveCount(2);
});

test('observeCategory returns an empty collection when nothing matches', function () {
    $check = app(ObserveCategory::class)->handle($this->token->id, 'inexistente');

    expect($check->success)->toBeTrue();
    expect($check->data)->toBeEmpty();
});

test('ObserveCategory ignores advices of another data space', function () {
    PastoralAdvices::create(['access_token_id' => AccessToken::factory()->create()->id, 'category' => 'Casamento', 'advice' => 'De outro usuário.']);

    $check = app(ObserveCategory::class)->handle($this->token->id, 'cas');

    expect($check->data->all())->toBe([]);
});
