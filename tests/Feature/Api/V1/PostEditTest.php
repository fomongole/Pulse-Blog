<?php

use App\Models\Post;
use App\Models\PostImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => Storage::fake('public'));

/**
 * A post whose images exist both in the database and on the fake disk.
 */
function postWithImages(User $author, int $count = 2, ?string $body = 'Hello'): Post
{
    $post = Post::factory()->for($author)->create(['body' => $body]);

    for ($i = 0; $i < $count; $i++) {
        PostImage::factory()->for($post)->create([
            'path' => UploadedFile::fake()->image("p{$i}.jpg")->store('posts', 'public'),
            'caption' => "Caption {$i}",
            'position' => $i,
        ]);
    }

    return $post->load('images');
}

// ---------- Edit text ----------

it('requires authentication to edit a post', function () {
    $post = Post::factory()->create();

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => 'x'])->assertUnauthorized();
});

it('lets the author edit the text', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create(['body' => 'Old text']);
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => '  New text  '])
        ->assertOk()
        ->assertJsonPath('data.body', 'New text');

    $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'New text']);
});

it('allows clearing the text when the post has images', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1);
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => null])
        ->assertOk()
        ->assertJsonPath('data.body', null);
});

it('rejects clearing the text when the post has no images', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create(['body' => 'Keep me']);
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');

    $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Keep me']);
});

it('requires the body field to be sent', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

it('rejects text longer than 2000 characters', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => str_repeat('a', 2001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

it('forbids editing someone else’s post', function () {
    $post = Post::factory()->create(['body' => 'Original']);
    Sanctum::actingAs(User::factory()->create());

    $this->putJson("/api/v1/posts/{$post->id}", ['body' => 'Hijacked'])->assertForbidden();

    $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => 'Original']);
});

// ---------- Add images ----------

it('requires authentication to add images', function () {
    $post = Post::factory()->create();

    $this->postJson("/api/v1/posts/{$post->id}/images", ['images' => postImages(1)])
        ->assertUnauthorized();
});

it('appends new images after the existing ones', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1);
    Sanctum::actingAs($author);

    $response = $this->postJson("/api/v1/posts/{$post->id}/images", ['images' => postImages(2)])
        ->assertCreated()
        ->assertJsonCount(3, 'data.images');

    expect($response->json('data.images.*.position'))->toBe([0, 1, 2])
        ->and($response->json('data.images.*.caption'))->toBe(['Caption 0', 'Photo 1', 'Photo 2']);
});

it('allows filling a post up to exactly 4 images', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 2);
    Sanctum::actingAs($author);

    $this->postJson("/api/v1/posts/{$post->id}/images", ['images' => postImages(2)])
        ->assertCreated()
        ->assertJsonCount(4, 'data.images');
});

it('rejects adding images beyond 4 in total and stores no files', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 3);
    Sanctum::actingAs($author);

    $this->postJson("/api/v1/posts/{$post->id}/images", ['images' => postImages(2)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');

    expect($post->images()->count())->toBe(3)
        ->and(Storage::disk('public')->allFiles('posts'))->toHaveCount(3);
});

it('requires at least one image when adding', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create();
    Sanctum::actingAs($author);

    $this->postJson("/api/v1/posts/{$post->id}/images", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');
});

it('rejects non-image files when adding', function () {
    $author = User::factory()->create();
    $post = Post::factory()->for($author)->create();
    Sanctum::actingAs($author);

    $this->postJson("/api/v1/posts/{$post->id}/images", [
        'images' => [['file' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')]],
    ])->assertUnprocessable()->assertJsonValidationErrors('images.0.file');
});

it('forbids adding images to someone else’s post', function () {
    $post = postWithImages(User::factory()->create(), 1);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/images", ['images' => postImages(1)])
        ->assertForbidden();

    expect($post->images()->count())->toBe(1);
});

// ---------- Edit caption ----------

it('updates an image caption', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 2);
    $image = $post->images->first();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}/images/{$image->id}", ['caption' => 'A better caption'])
        ->assertOk()
        ->assertJsonPath('data.images.0.caption', 'A better caption');
});

it('clears an image caption', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1);
    $image = $post->images->first();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}/images/{$image->id}", ['caption' => null])
        ->assertOk()
        ->assertJsonPath('data.images.0.caption', null);
});

it('requires the caption field to be sent', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1);
    $image = $post->images->first();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$post->id}/images/{$image->id}", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('caption');
});

it('returns 404 when the image belongs to a different post', function () {
    $author = User::factory()->create();
    $mine = postWithImages($author, 1);
    $theirs = postWithImages(User::factory()->create(), 1);
    $foreignImage = $theirs->images->first();
    Sanctum::actingAs($author);

    $this->putJson("/api/v1/posts/{$mine->id}/images/{$foreignImage->id}", ['caption' => 'x'])
        ->assertNotFound();

    $this->deleteJson("/api/v1/posts/{$mine->id}/images/{$foreignImage->id}")
        ->assertNotFound();

    $this->assertDatabaseHas('post_images', ['id' => $foreignImage->id]);
});

it('forbids editing a caption on someone else’s post', function () {
    $post = postWithImages(User::factory()->create(), 1);
    $image = $post->images->first();
    Sanctum::actingAs(User::factory()->create());

    $this->putJson("/api/v1/posts/{$post->id}/images/{$image->id}", ['caption' => 'x'])
        ->assertForbidden();

    $this->assertDatabaseHas('post_images', ['id' => $image->id, 'caption' => 'Caption 0']);
});

// ---------- Remove image ----------

it('removes an image, deletes its file and renumbers the rest', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 3);
    [$first, $second, $third] = $post->images->all();
    Sanctum::actingAs($author);

    $response = $this->deleteJson("/api/v1/posts/{$post->id}/images/{$second->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.images');

    expect($response->json('data.images.*.position'))->toBe([0, 1])
        ->and($response->json('data.images.*.caption'))->toBe(['Caption 0', 'Caption 2']);

    Storage::disk('public')->assertMissing($second->path);
    Storage::disk('public')->assertExists($first->path);
    Storage::disk('public')->assertExists($third->path);
});

it('refuses to remove the last image of a post without text', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1, body: null);
    $image = $post->images->first();
    Sanctum::actingAs($author);

    $this->deleteJson("/api/v1/posts/{$post->id}/images/{$image->id}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');

    $this->assertDatabaseHas('post_images', ['id' => $image->id]);
    Storage::disk('public')->assertExists($image->path);
});

it('allows removing the last image when the post has text', function () {
    $author = User::factory()->create();
    $post = postWithImages($author, 1, body: 'Still has words');
    $image = $post->images->first();
    Sanctum::actingAs($author);

    $this->deleteJson("/api/v1/posts/{$post->id}/images/{$image->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data.images');

    Storage::disk('public')->assertMissing($image->path);
});

it('forbids removing an image from someone else’s post', function () {
    $post = postWithImages(User::factory()->create(), 1);
    $image = $post->images->first();
    Sanctum::actingAs(User::factory()->create());

    $this->deleteJson("/api/v1/posts/{$post->id}/images/{$image->id}")->assertForbidden();

    $this->assertDatabaseHas('post_images', ['id' => $image->id]);
    Storage::disk('public')->assertExists($image->path);
});