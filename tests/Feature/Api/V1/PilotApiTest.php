<?php

use App\Enums\ExportStatus;
use App\Models\AccessToken;
use App\Models\Export;
use App\Models\Notes;
use App\Models\Planner;
use App\Models\PrincipleTopic;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake((string) config('exports.disk', 'local'));
    $this->space = AccessToken::factory()->create();
    $this->otherSpace = AccessToken::factory()->create();
    $this->user = User::factory()->create(['access_token_id' => $this->space->id]);
});

function actingWithToken(User $user): Illuminate\Foundation\Testing\TestCase
{
    return test()->withToken($user->createToken('web')->plainTextToken);
}

test('a user without a data space gets 403 on data routes', function () {
    $loose = User::factory()->create(['access_token_id' => null]);

    actingWithToken($loose)->getJson('/api/v1/planners')
        ->assertForbidden()
        ->assertJsonPath('message', 'Sua conta ainda não está ligada a um espaço de dados. Fale com o administrador.');
});

test('a revoked data space gets 403', function () {
    $this->space->update(['revoked_at' => now()]);

    actingWithToken($this->user)->getJson('/api/v1/planners')->assertForbidden();
});

test('planners list only the user data space, with progress', function () {
    Planner::factory()->create(['access_token_id' => $this->space->id, 'name' => 'Meu planner']);
    Planner::factory()->create(['access_token_id' => $this->otherSpace->id, 'name' => 'Planner de outro']);

    actingWithToken($this->user)->getJson('/api/v1/planners')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Meu planner')
        ->assertJsonPath('data.0.progress', ['read' => 0, 'total' => 0, 'percent' => 0]);
});

test('creating a planner trims, stores in the user space and returns 201', function () {
    actingWithToken($this->user)->postJson('/api/v1/planners', ['name' => '  Graça  ', 'objective' => '', 'target_date' => '2027-01-31'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Graça')
        ->assertJsonPath('data.objective', null)
        ->assertJsonPath('data.target_date', '2027-01-31');

    expect(Planner::where('access_token_id', $this->space->id)->count())->toBe(1);
});

test('planner validation answers in portuguese', function () {
    actingWithToken($this->user)->postJson('/api/v1/planners', ['name' => '', 'target_date' => 'ontem'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Dê um nome ao planner.')
        ->assertJsonPath('errors.target_date.0', 'Escolha uma data válida ou deixe em branco.');
});

test('principle topics list with count, create and refuse duplicates', function () {
    PrincipleTopic::factory()->create(['title' => 'Soteriologia', 'slug' => 'soteriologia']);

    actingWithToken($this->user)->getJson('/api/v1/principle-topics')
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Soteriologia')
        ->assertJsonPath('data.0.principles_count', 0);

    actingWithToken($this->user)->postJson('/api/v1/principle-topics', ['title' => 'Eclesiologia'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'eclesiologia');

    actingWithToken($this->user)->postJson('/api/v1/principle-topics', ['title' => 'Soteriologia'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.title.0', 'Já existe um tema cadastrado com este título.');
});

test('principles to study report returns a count', function () {
    actingWithToken($this->user)->getJson('/api/v1/reports/principles-to-study')
        ->assertOk()
        ->assertJsonStructure(['data' => ['count']]);
});

test('search is empty without a term and only finds notes of the user space', function () {
    Notes::factory()->create(['access_token_id' => $this->space->id, 'title' => 'Justificação pela fé']);
    Notes::factory()->create(['access_token_id' => $this->otherSpace->id, 'title' => 'Justificação alheia']);

    actingWithToken($this->user)->getJson('/api/v1/search?q=')->assertOk()->assertJsonCount(0, 'data');

    actingWithToken($this->user)->getJson('/api/v1/search?q=Justificação')
        ->assertOk()
        ->assertJsonFragment(['title' => 'Justificação pela fé', 'type' => 'nota'])
        ->assertJsonMissing(['title' => 'Justificação alheia']);
});

test('exports list only the user space and ready ones carry a signed download link that works', function () {
    $ready = Export::factory()->completed()->create(['access_token_id' => $this->space->id]);
    Storage::disk($ready->disk)->put($ready->path, 'binary');
    Export::factory()->create(['access_token_id' => $this->space->id, 'status' => ExportStatus::Processing]);
    Export::factory()->completed()->create(['access_token_id' => $this->otherSpace->id]);

    $response = actingWithToken($this->user)->getJson('/api/v1/exports')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.retention_days', config()->integer('exports.retention_days'));

    $readyRow = collect($response->json('data'))->firstWhere('id', $ready->id);
    expect($readyRow['download_url'])->toBeString()
        ->and(collect($response->json('data'))->firstWhere('in_progress', true)['download_url'])->toBeNull();

    $this->get($readyRow['download_url'])->assertOk()->assertDownload($ready->filename);
});

test('the file route refuses unsigned or expired links', function () {
    $ready = Export::factory()->completed()->create(['access_token_id' => $this->space->id]);
    Storage::disk($ready->disk)->put($ready->path, 'binary');

    $this->getJson("/api/v1/exports/{$ready->id}/file")->assertForbidden();

    $expired = URL::temporarySignedRoute('api.v1.exports.file', now()->minus(minutes: 1), ['export' => $ready->id]);
    $this->getJson($expired)->assertForbidden();
});

test('deleting an export removes own ones and answers 404 for others', function () {
    $mine = Export::factory()->completed()->create(['access_token_id' => $this->space->id]);
    Storage::disk($mine->disk)->put($mine->path, 'binary');
    $theirs = Export::factory()->create(['access_token_id' => $this->otherSpace->id]);

    actingWithToken($this->user)->deleteJson("/api/v1/exports/{$theirs->id}")->assertNotFound();
    actingWithToken($this->user)->deleteJson("/api/v1/exports/{$mine->id}")->assertNoContent();

    expect(Export::find($mine->id))->toBeNull()
        ->and(Export::find($theirs->id))->not->toBeNull();
    Storage::disk($mine->disk)->assertMissing($mine->path);
});
