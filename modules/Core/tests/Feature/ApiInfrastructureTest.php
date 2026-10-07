<?php

use Illuminate\Support\Facades\Route;

it('renders API errors as RFC 9457 problem details', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonStructure(['type', 'title', 'status', 'instance'])
        ->assertJsonPath('status', 404);
});

it('renders validation errors as problem details with field errors', function () {
    $this->postJson('/api/v1/auth/token', [])
        ->assertUnprocessable()
        ->assertJsonPath('status', 422)
        ->assertJsonStructure(['errors' => ['email', 'password', 'device_name']]);
});

it('replays responses for a repeated Idempotency-Key and rejects payload reuse', function () {
    $counter = 0;
    Route::post('/api/v1/_test/idempotent', function () use (&$counter) {
        return response()->json(['call' => ++$counter], 201);
    })->middleware(['api', 'idempotent']);

    $first = $this->postJson('/api/v1/_test/idempotent', ['a' => 1], ['Idempotency-Key' => 'k-1'])->assertCreated();
    $second = $this->postJson('/api/v1/_test/idempotent', ['a' => 1], ['Idempotency-Key' => 'k-1'])->assertCreated();

    expect($second->json('call'))->toBe($first->json('call'))
        ->and($second->headers->get('Idempotent-Replayed'))->toBe('true');

    $this->postJson('/api/v1/_test/idempotent', ['a' => 2], ['Idempotency-Key' => 'k-1'])->assertStatus(422);
    $this->postJson('/api/v1/_test/idempotent', ['a' => 1], ['Idempotency-Key' => 'k-2'])->assertJsonPath('call', 2);
});
