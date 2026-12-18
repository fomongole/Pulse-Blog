<?php

use App\DTOs\CreatePostData;
use App\Models\Post;
use App\Models\PostImage;
use App\Models\User;
use App\Services\PostService;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

function postImages(int $count): array
{
    return collect(range(1, $count))->map(fn (int $i) => [
        'file' => UploadedFile::fake()->image("photo{$i}.jpg", 200, 200),
        'caption' => "Photo {$i}",
    ])->all();
}

// ---------- Create ----------

it('requires authentication to create a post', function () {
    $this->postJson('/api/v1/posts', ['body' => 'Hello'])->assertUnauthorized();
});

it('creates a text-only post', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/posts', ['body' => 'My first post'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'My first post')
        ->assertJsonPath('data.author.username', $user->profile->username)
        ->assertJsonCount(0, 'data.images');

    $this->assertDatabaseHas('posts', ['user_id' => $user->id, 'body' => 'My first post']);
});

it('creates a post with captioned images in order', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson('/api/v1/posts', [
        'body' => 'Weekend trip',
        'images' => postImages(3),
    ])->assertCreated()->assertJsonCount(3, 'data.images');

    expect($response->json('data.images.*.caption'))->toBe(['Photo 1', 'Photo 2', 'Photo 3'])
        ->and($response->json('data.images.*.position'))->toBe([0, 1, 2]);

    foreach (PostImage::all() as $image) {
        Storage::disk('public')->assertExists($image->path);
    }
});

it('creates an image-only post without a caption', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', [
        'images' => [['file' => UploadedFile::fake()->image('a.png')]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.body', null)
        ->assertJsonPath('data.images.0.caption', null);
});

it('rejects a post with no text and no images', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['body', 'images']);

    $this->assertDatabaseCount('posts', 0);
});

it('rejects more than 4 images', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', ['images' => postImages(5)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');

    $this->assertDatabaseCount('posts', 0);
});

it('rejects files that are not images', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', [
        'images' => [['file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')]],
    ])->assertUnprocessable()->assertJsonValidationErrors('images.0.file');
});

it('rejects an image larger than 5 MB', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', [
        'images' => [['file' => UploadedFile::fake()->image('big.jpg')->size(6000)]],
    ])->assertUnprocessable()->assertJsonValidationErrors('images.0.file');
});

it('rejects a caption longer than 255 characters', function () {
    Storage::fake('public');
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts', [
        'images' => [[
            'file' => UploadedFile::fake()->image('a.jpg'),
            'caption' => str_repeat('a', 256),
        ]],
    ])->assertUnprocessable()->assertJsonValidationErrors('images.0.caption');
});

it('enforces the post rules in the service too, for non-HTTP callers', function () {
    $user = User::factory()->create();

    expect(fn () => app(PostService::class)->create($user, new CreatePostData(null, [])))
        ->toThrow(ValidationException::class);
});

// ---------- Read ----------

it('requires authentication to read the feed', function () {
    $this->getJson('/api/v1/posts')->assertUnauthorized();
});

it('lists posts newest first with author and images, and no private data', function () {
    $author = User::factory()->create(['email' => 'secret@example.com']);
    $old = Post::factory()->for($author)->create(['created_at' => now()->subDay()]);
    $new = Post::factory()->for($author)->create(['created_at' => now()]);
    PostImage::factory()->for($new)->create();

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/posts')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonCount(1, 'data.0.images')
        ->assertJsonMissingPath('data.0.author.email')
        ->assertJsonStructure(['data', 'links', 'meta']);
});

it('paginates the feed', function () {
    Post::factory()->count(20)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/posts')->assertOk()->assertJsonCount(15, 'data');
    $this->getJson('/api/v1/posts?page=2')->assertOk()->assertJsonCount(5, 'data');
});

it('loads the feed in a constant number of queries (no N+1)', function () {
    Sanctum::actingAs(User::factory()->create());

    $seed = fn (int $n) => Post::factory()
        ->count($n)
        ->has(PostImage::factory()->count(2)->state(new Sequence(
            fn (Sequence $s) => ['position' => $s->index],
        )), 'images')
        ->create();

    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/v1/posts')->assertOk();

        return count(DB::getQueryLog());
    };

    $seed(3);
    $few = $countQueries();

    $seed(10);
    $many = $countQueries();

    expect($many)->toBe($few);
});

it('shows a single post', function () {
    $post = Post::factory()->create(['body' => 'Look at this']);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/posts/{$post->id}")
        ->assertOk()
        ->assertJsonPath('data.body', 'Look at this');
});

it('returns 404 for a missing post', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/posts/999999')->assertNotFound();
});

it('lists only the posts of one profile', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    Post::factory()->count(2)->for($author)->create();
    Post::factory()->count(3)->for($other)->create();

    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/profiles/{$author->profile->username}/posts")
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

// ---------- Delete ----------

it('lets the author delete a post and removes its image files', function () {
    Storage::fake('public');
    $author = User::factory()->create();
    Sanctum::actingAs($author);

    $this->postJson('/api/v1/posts', ['body' => 'Temp', 'images' => postImages(2)])->assertCreated();

    $post = Post::first();
    $paths = $post->images->pluck('path');

    $this->deleteJson("/api/v1/posts/{$post->id}")->assertNoContent();

    $this->assertDatabaseCount('posts', 0);
    $this->assertDatabaseCount('post_images', 0);
    $paths->each(fn (string $path) => Storage::disk('public')->assertMissing($path));
});

it('forbids deleting someone else’s post', function () {
    Storage::fake('public');
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->deleteJson("/api/v1/posts/{$post->id}")->assertForbidden();

    $this->assertDatabaseHas('posts', ['id' => $post->id]);
});

it('requires authentication to delete a post', function () {
    $post = Post::factory()->create();

    $this->deleteJson("/api/v1/posts/{$post->id}")->assertUnauthorized();
});