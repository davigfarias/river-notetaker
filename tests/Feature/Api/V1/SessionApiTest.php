<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    RateLimiter::clear('api-sessions:127.0.0.1');
});

test('correct e-mail and password return a bearer token that expires', function () {
    $user = User::factory()->create(['email' => 'davi@example.com', 'password' => 'senha-segura']);

    $response = $this->postJson('/api/v1/sessions', ['email' => 'davi@example.com', 'password' => 'senha-segura'])
        ->assertCreated()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $user->id);

    expect($response->json('data.token'))->toBeString()
        ->and(PersonalAccessToken::firstOrFail()->expires_at)->not->toBeNull();
});

test('wrong password returns 422 without a token', function () {
    User::factory()->create(['email' => 'davi@example.com', 'password' => 'senha-segura']);

    $this->postJson('/api/v1/sessions', ['email' => 'davi@example.com', 'password' => 'errada'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos.');

    expect(PersonalAccessToken::count())->toBe(0);
});

test('login is rate limited after 8 attempts', function () {
    foreach (range(1, 8) as $attempt) {
        $this->postJson('/api/v1/sessions', ['email' => 'x@example.com', 'password' => 'errada'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/sessions', ['email' => 'x@example.com', 'password' => 'errada'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Muitas tentativas. Aguarde alguns minutos e tente de novo.');
});

test('current session shows only the token owner', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $this->withToken($alice->createToken('web')->plainTextToken)
        ->getJson('/api/v1/sessions/current')
        ->assertOk()
        ->assertJsonPath('data.user.id', $alice->id)
        ->assertJsonMissing(['email' => $bob->email]);
});

test('without token the api answers 401 in portuguese', function () {
    $this->getJson('/api/v1/sessions/current')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Sessão inválida ou expirada. Entre de novo.');
});

test('logout revokes the token', function () {
    $user = User::factory()->create();
    $plainToken = $user->createToken('web')->plainTextToken;

    $this->withToken($plainToken)->deleteJson('/api/v1/sessions/current')->assertNoContent();

    expect(PersonalAccessToken::count())->toBe(0);

    app('auth')->forgetGuards();

    $this->withToken($plainToken)->getJson('/api/v1/sessions/current')->assertUnauthorized();
});

test('expired token is refused', function () {
    $user = User::factory()->create();
    $plainToken = $user->createToken('web', ['*'], now()->minus(minutes: 1))->plainTextToken;

    $this->withToken($plainToken)->getJson('/api/v1/sessions/current')->assertUnauthorized();
});

test('cors allows only the river web origin', function () {
    config(['cors.allowed_origins' => ['http://river-notetaker-web.test']]);

    $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/sessions', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($preflight('http://river-notetaker-web.test')->headers->get('Access-Control-Allow-Origin'))->toBe('http://river-notetaker-web.test')
        ->and($preflight('http://evil.test')->headers->get('Access-Control-Allow-Origin'))->not->toBe('http://evil.test');
});
