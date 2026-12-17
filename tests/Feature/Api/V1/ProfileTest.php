<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// ---------- Creation ----------

it('creates a profile with a generated username on registration', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Amina Nakato',
        'email' => 'amina@example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertCreated();

    expect($response->json('data.profile.username'))->toStartWith('amina_nakato_');

    $this->assertDatabaseHas('profiles', ['user_id' => $response->json('data.id')]);
});

// ---------- Viewing ----------

it('requires authentication to view a profile', function () {
    $user = User::factory()->create();

    $this->getJson('/api/v1/profiles/'.$user->profile->username)->assertUnauthorized();
});

it('shows a public profile without private data', function () {
    $owner = User::factory()->create(['name' => 'Brian', 'email' => 'brian@example.com']);
    $owner->profile->update(['username' => 'brian_k', 'bio' => 'Hello there']);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/profiles/brian_k')
        ->assertOk()
        ->assertJsonPath('data.username', 'brian_k')
        ->assertJsonPath('data.name', 'Brian')
        ->assertJsonPath('data.bio', 'Hello there')
        ->assertJsonMissingPath('data.email')
        ->assertJsonMissingPath('data.phone');
});

it('returns 404 for an unknown username', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/profiles/nobody_here')->assertNotFound();
});

it('includes the profile on /me', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.profile.username', $user->profile->username);
});

// ---------- Updating ----------

it('lets the owner update their username and bio', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/profiles/'.$user->profile->username, [
        'username' => 'Amina_K',
        'bio' => 'Photographer in Kampala',
    ])
        ->assertOk()
        ->assertJsonPath('data.username', 'amina_k')   // lowercased
        ->assertJsonPath('data.bio', 'Photographer in Kampala');

    $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'username' => 'amina_k']);
});

it('allows saving without changing the username', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/profiles/'.$user->profile->username, [
        'username' => $user->profile->username,
        'bio' => 'Only the bio changed',
    ])->assertOk();
});

it('rejects a username that is already taken', function () {
    $other = User::factory()->create();
    $other->profile->update(['username' => 'taken_name']);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/profiles/'.$user->profile->username, [
        'username' => 'TAKEN_NAME',
        'bio' => null,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');
});

it('rejects an invalid username format', function (string $username) {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/profiles/'.$user->profile->username, ['username' => $username])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username');
})->with(['has space', 'bad-dash', 'ab', 'émoji_ñ', str_repeat('a', 31)]);

it('forbids updating someone else’s profile', function () {
    $victim = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->putJson('/api/v1/profiles/'.$victim->profile->username, [
        'username' => 'hijacked',
        'bio' => 'nope',
    ])->assertForbidden();

    $this->assertDatabaseMissing('profiles', ['username' => 'hijacked']);
});

// ---------- Avatar ----------

it('uploads an avatar', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/profiles/'.$user->profile->username.'/avatar', [
        'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
    ])->assertOk();

    expect($response->json('data.avatar_url'))->not->toBeNull();
    Storage::disk('public')->assertExists($user->profile->fresh()->avatar_path);
});

it('deletes the old avatar file when a new one is uploaded', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $url = '/api/v1/profiles/'.$user->profile->username.'/avatar';

    $this->postJson($url, ['avatar' => UploadedFile::fake()->image('one.jpg')])->assertOk();
    $firstPath = $user->profile->fresh()->avatar_path;

    $this->postJson($url, ['avatar' => UploadedFile::fake()->image('two.png')])->assertOk();

    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($user->profile->fresh()->avatar_path);
});

it('rejects a non-image avatar', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/profiles/'.$user->profile->username.'/avatar', [
        'avatar' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
    ])->assertUnprocessable()->assertJsonValidationErrors('avatar');
});

it('rejects an avatar larger than 2 MB', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/profiles/'.$user->profile->username.'/avatar', [
        'avatar' => UploadedFile::fake()->image('big.jpg')->size(3000),
    ])->assertUnprocessable()->assertJsonValidationErrors('avatar');
});

it('forbids uploading an avatar to someone else’s profile', function () {
    Storage::fake('public');
    $victim = User::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/profiles/'.$victim->profile->username.'/avatar', [
        'avatar' => UploadedFile::fake()->image('x.jpg'),
    ])->assertForbidden();

    expect($victim->profile->fresh()->avatar_path)->toBeNull();
});

it('removes an avatar and its file', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $base = '/api/v1/profiles/'.$user->profile->username.'/avatar';

    $this->postJson($base, ['avatar' => UploadedFile::fake()->image('me.jpg')])->assertOk();
    $path = $user->profile->fresh()->avatar_path;

    $this->deleteJson($base)->assertOk()->assertJsonPath('data.avatar_url', null);

    Storage::disk('public')->assertMissing($path);
    expect($user->profile->fresh()->avatar_path)->toBeNull();
});