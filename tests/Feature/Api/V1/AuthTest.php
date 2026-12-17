<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

const PASSWORD = 'correct-horse-battery';

function registerPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Amina Nakato',
        'email' => 'amina@example.com',
        'password' => PASSWORD,
        'password_confirmation' => PASSWORD,
    ], $overrides);
}

// ---------- Register ----------

it('registers a user with an email and returns a token', function () {
    $this->postJson('/api/v1/auth/register', registerPayload(['email' => 'Amina@Example.com']))
        ->assertCreated()
        ->assertJsonPath('data.email', 'amina@example.com')
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'phone', 'created_at'], 'token']);

    $this->assertDatabaseHas('users', ['email' => 'amina@example.com']);
});

it('registers a user with a phone only and stores it normalized', function () {
    $this->postJson('/api/v1/auth/register', registerPayload(['email' => null, 'phone' => '0701234567']))
        ->assertCreated()
        ->assertJsonPath('data.phone', '+256701234567');

    $this->assertDatabaseHas('users', ['phone' => '+256701234567', 'email' => null]);
});

it('requires an email or a phone', function () {
    $this->postJson('/api/v1/auth/register', registerPayload(['email' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'phone']);
});

it('rejects an invalid phone number', function () {
    $this->postJson('/api/v1/auth/register', registerPayload(['email' => null, 'phone' => '12345']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

it('rejects a duplicate email regardless of case', function () {
    User::factory()->create(['email' => 'amina@example.com']);

    $this->postJson('/api/v1/auth/register', registerPayload(['email' => 'AMINA@example.com']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('rejects a duplicate phone written in a different format', function () {
    User::factory()->create(['email' => null, 'phone' => '+256701234567']);

    $this->postJson('/api/v1/auth/register', registerPayload(['email' => null, 'phone' => '0701 234 567']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
});

it('requires a confirmed password', function () {
    $this->postJson('/api/v1/auth/register', registerPayload(['password_confirmation' => 'different']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');
});

// ---------- Login ----------

it('logs in with an email', function () {
    User::factory()->create(['email' => 'amina@example.com']); // factory password is "password"

    $this->postJson('/api/v1/auth/login', ['login' => 'AMINA@example.com', 'password' => 'password'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'email'], 'token']);
});

it('logs in with a phone number in local format', function () {
    User::factory()->create(['email' => null, 'phone' => '+256701234567']);

    $this->postJson('/api/v1/auth/login', ['login' => '0701234567', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.phone', '+256701234567');
});

it('rejects a wrong password with a generic error', function () {
    User::factory()->create(['email' => 'amina@example.com']);

    $this->postJson('/api/v1/auth/login', ['login' => 'amina@example.com', 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('login');
});

it('gives the same error for an unknown account', function () {
    $this->postJson('/api/v1/auth/login', ['login' => 'nobody@example.com', 'password' => 'whatever'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('login');
});

it('throttles repeated login attempts', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['login' => 'x@example.com', 'password' => 'bad'])
            ->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', ['login' => 'x@example.com', 'password' => 'bad'])
        ->assertTooManyRequests();
});

// ---------- Me & logout ----------

it('rejects /me without a token', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('returns the authenticated user on /me', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});