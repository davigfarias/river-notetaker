<?php

use App\Models\AccessToken;
use App\Models\User;

beforeEach(function () {
    config(['river.admin_token' => 'admin-secret']);
});

test('admin token creates a user linked to an access token', function () {
    $accessToken = AccessToken::factory()->create();

    $this->withToken('admin-secret')
        ->postJson('/api/v1/users', [
            'name' => 'Davi',
            'email' => 'davi@example.com',
            'password' => 'senha-segura',
            'access_token_id' => $accessToken->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'davi@example.com')
        ->assertJsonPath('data.access_token_id', $accessToken->id)
        ->assertJsonMissingPath('data.password');

    $user = User::where('email', 'davi@example.com')->firstOrFail();
    expect($user->access_token_id)->toBe($accessToken->id)
        ->and($user->password)->not->toBe('senha-segura');
});

test('missing or wrong admin token is refused with 401', function (?string $token) {
    $request = $token === null ? $this : $this->withToken($token);

    $request->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'senha-segura'])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Token de administrador ausente ou incorreto.');

    expect(User::count())->toBe(0);
})->with([null, 'wrong-token']);

test('registration is switched off when RIVER_ADMIN_TOKEN is empty', function () {
    config(['river.admin_token' => null]);

    $this->withToken('anything')
        ->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'senha-segura'])
        ->assertServiceUnavailable();
});

test('invalid payload returns portuguese validation errors', function () {
    User::factory()->create(['email' => 'davi@example.com']);

    $this->withToken('admin-secret')
        ->postJson('/api/v1/users', ['name' => '', 'email' => 'davi@example.com', 'password' => '123', 'access_token_id' => 999])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Informe o nome.')
        ->assertJsonPath('errors.email.0', 'Já existe um usuário com esse e-mail.')
        ->assertJsonPath('errors.password.0', 'A senha precisa ter pelo menos 8 caracteres.')
        ->assertJsonPath('errors.access_token_id.0', 'Esse access_token_id não existe.');
});
