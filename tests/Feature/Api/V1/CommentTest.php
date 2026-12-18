<?php

use App\DTOs\CreateCommentData;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\CommentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

// ---------- Create ----------

it('requires authentication to comment', function () {
    $post = Post::factory()->create();

    $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => 'Hi'])->assertUnauthorized();
});

it('creates a top-level comment', function () {
    $post = Post::factory()->create();
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => '  Nice post  '])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Nice post')
        ->assertJsonPath('data.parent_id', null)
        ->assertJsonPath('data.reply_to', null)
        ->assertJsonPath('data.replies_count', 0)
        ->assertJsonPath('data.author.username', $user->profile->username);

    $this->assertDatabaseHas('comments', [
        'post_id' => $post->id,
        'user_id' => $user->id,
        'parent_id' => null,
        'reply_to_comment_id' => null,
    ]);
});

it('returns 404 when commenting on a missing post', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/posts/999999/comments', ['body' => 'Hi'])->assertNotFound();
});

it('requires a body', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

it('rejects a whitespace-only body', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => '     '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

it('rejects a comment longer than 1000 characters', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => str_repeat('a', 1001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

it('replies to a top-level comment', function () {
    $root = Comment::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$root->post_id}/comments", [
        'body' => 'Agreed',
        'reply_to_comment_id' => $root->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', $root->id)
        ->assertJsonPath('data.reply_to.comment_id', $root->id)
        ->assertJsonPath('data.reply_to.username', $root->user->profile->username)
        ->assertJsonMissingPath('data.replies_count');
});

it('keeps a reply to a reply in the same thread and records who it answers', function () {
    $root = Comment::factory()->create();
    $first = Comment::factory()->replyTo($root)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$root->post_id}/comments", [
        'body' => 'Thanks!',
        'reply_to_comment_id' => $first->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.parent_id', $root->id)                    // the thread root, not $first
        ->assertJsonPath('data.reply_to.comment_id', $first->id)         // the exact comment answered
        ->assertJsonPath('data.reply_to.username', $first->user->profile->username);
});

it('rejects a reply to a comment that belongs to another post', function () {
    $foreign = Comment::factory()->create();
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", [
        'body' => 'Wrong place',
        'reply_to_comment_id' => $foreign->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reply_to_comment_id');

    $this->assertDatabaseCount('comments', 1);
});

it('rejects a reply to a comment that does not exist', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", [
        'body' => 'Hello?',
        'reply_to_comment_id' => 999999,
    ])->assertUnprocessable()->assertJsonValidationErrors('reply_to_comment_id');
});

it('rejects a non-integer reply target', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/v1/posts/{$post->id}/comments", [
        'body' => 'Hello?',
        'reply_to_comment_id' => 'abc',
    ])->assertUnprocessable()->assertJsonValidationErrors('reply_to_comment_id');
});

it('enforces the comment rules in the service too, for non-HTTP callers', function () {
    $post = Post::factory()->create();
    $user = User::factory()->create();

    expect(fn () => app(CommentService::class)->create($user, $post, new CreateCommentData('   ')))
        ->toThrow(ValidationException::class);
});

// ---------- Read ----------

it('requires authentication to read comments', function () {
    $post = Post::factory()->create();

    $this->getJson("/api/v1/posts/{$post->id}/comments")->assertUnauthorized();
});

it('lists top-level comments newest first with reply counts, without the replies', function () {
    $post = Post::factory()->create();
    $old = Comment::factory()->for($post)->create(['created_at' => now()->subHour()]);
    $new = Comment::factory()->for($post)->create();
    Comment::factory()->count(2)->replyTo($new)->create();
    Comment::factory()->create(); // a comment on another post

    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/posts/{$post->id}/comments")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.0.replies_count', 2)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonPath('data.1.replies_count', 0)
        ->assertJsonMissingPath('data.0.author.email')
        ->assertJsonStructure(['data', 'links', 'meta']);
});

it('paginates top-level comments', function () {
    $post = Post::factory()->create();
    Comment::factory()->count(20)->for($post)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/posts/{$post->id}/comments")->assertOk()->assertJsonCount(15, 'data');
    $this->getJson("/api/v1/posts/{$post->id}/comments?page=2")->assertOk()->assertJsonCount(5, 'data');
});

it('returns 404 when listing comments of a missing post', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/posts/999999/comments')->assertNotFound();
});

it('lists top-level comments in a constant number of queries (no N+1)', function () {
    $post = Post::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $seed = fn (int $n) => Comment::factory()->count($n)->for($post)->create()->each(
        fn (Comment $root) => Comment::factory()->count(2)->replyTo($root)->create()
    );

    $countQueries = function () use ($post): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/posts/{$post->id}/comments")->assertOk();

        return count(DB::getQueryLog());
    };

    $seed(3);
    $few = $countQueries();

    $seed(10);
    $many = $countQueries();

    expect($many)->toBe($few);
});

it('lists the replies of a thread oldest first, with who each one answers', function () {
    $root = Comment::factory()->create();
    $later = Comment::factory()->replyTo($root)->create(['created_at' => now()]);
    $earlier = Comment::factory()->replyTo($root)->create(['created_at' => now()->subHour()]);
    Comment::factory()->create(); // another thread

    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/comments/{$root->id}/replies")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $earlier->id)
        ->assertJsonPath('data.1.id', $later->id)
        ->assertJsonPath('data.0.reply_to.comment_id', $root->id)
        ->assertJsonPath('data.0.reply_to.username', $root->user->profile->username);
});

it('returns 404 when asking for the replies of a reply', function () {
    $root = Comment::factory()->create();
    $reply = Comment::factory()->replyTo($root)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/comments/{$reply->id}/replies")->assertNotFound();
});

it('lists replies in a constant number of queries (no N+1)', function () {
    $root = Comment::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $seed = fn (int $n) => Comment::factory()->count($n)->replyTo($root)->create();

    $countQueries = function () use ($root): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/v1/comments/{$root->id}/replies")->assertOk();

        return count(DB::getQueryLog());
    };

    $seed(3);
    $few = $countQueries();

    $seed(10);
    $many = $countQueries();

    expect($many)->toBe($few);
});

it('shows the total comment count, replies included, on posts', function () {
    $post = Post::factory()->create();
    $root = Comment::factory()->for($post)->create();
    Comment::factory()->count(2)->replyTo($root)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/posts/{$post->id}")->assertOk()->assertJsonPath('data.comments_count', 3);
    $this->getJson('/api/v1/posts')->assertOk()->assertJsonPath('data.0.comments_count', 3);
});

// ---------- Update ----------

it('requires authentication to edit a comment', function () {
    $comment = Comment::factory()->create();

    $this->putJson("/api/v1/comments/{$comment->id}", ['body' => 'x'])->assertUnauthorized();
});

it('lets the author edit their comment', function () {
    $comment = Comment::factory()->create(['body' => 'Old']);
    Sanctum::actingAs($comment->user);

    $this->putJson("/api/v1/comments/{$comment->id}", ['body' => '  New  '])
        ->assertOk()
        ->assertJsonPath('data.body', 'New');

    $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'New']);
});

it('forbids editing someone else’s comment', function () {
    $comment = Comment::factory()->create(['body' => 'Original']);
    Sanctum::actingAs(User::factory()->create());

    $this->putJson("/api/v1/comments/{$comment->id}", ['body' => 'Hijacked'])->assertForbidden();

    $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original']);
});

it('forbids the post owner from editing a comment they did not write', function () {
    $post = Post::factory()->create();
    $comment = Comment::factory()->for($post)->create(['body' => 'Original']);
    Sanctum::actingAs($post->user);

    $this->putJson("/api/v1/comments/{$comment->id}", ['body' => 'Edited by owner'])->assertForbidden();

    $this->assertDatabaseHas('comments', ['id' => $comment->id, 'body' => 'Original']);
});

it('rejects a blank comment edit', function () {
    $comment = Comment::factory()->create();
    Sanctum::actingAs($comment->user);

    $this->putJson("/api/v1/comments/{$comment->id}", ['body' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('body');
});

// ---------- Delete ----------

it('requires authentication to delete a comment', function () {
    $comment = Comment::factory()->create();

    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertUnauthorized();
});

it('lets the author delete their own comment', function () {
    $comment = Comment::factory()->create();
    Sanctum::actingAs($comment->user);

    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertNoContent();

    $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
});

it('lets the post owner delete any comment on their post', function () {
    $post = Post::factory()->create();
    $comment = Comment::factory()->for($post)->create();
    Sanctum::actingAs($post->user);

    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertNoContent();

    $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
});

it('forbids deleting a comment as a stranger', function () {
    $comment = Comment::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->deleteJson("/api/v1/comments/{$comment->id}")->assertForbidden();

    $this->assertDatabaseHas('comments', ['id' => $comment->id]);
});

it('deletes the whole thread when its top-level comment is deleted', function () {
    $post = Post::factory()->create();
    $root = Comment::factory()->for($post)->create();
    $reply = Comment::factory()->replyTo($root)->create();
    Comment::factory()->replyTo($reply)->create();            // a reply to a reply
    $survivor = Comment::factory()->for($post)->create();     // a different thread

    Sanctum::actingAs($root->user);

    $this->deleteJson("/api/v1/comments/{$root->id}")->assertNoContent();

    expect(Comment::pluck('id')->all())->toBe([$survivor->id]);
});

it('keeps the answers when a reply is deleted and clears who they answered', function () {
    $root = Comment::factory()->create();
    $first = Comment::factory()->replyTo($root)->create();
    $answer = Comment::factory()->replyTo($first)->create();

    Sanctum::actingAs($first->user);

    $this->deleteJson("/api/v1/comments/{$first->id}")->assertNoContent();

    $answer->refresh();
    expect($answer->parent_id)->toBe($root->id)
        ->and($answer->reply_to_comment_id)->toBeNull();

    // The client sees: it is a reply (parent_id set) whose reply_to is null = "deleted comment".
    $this->getJson("/api/v1/comments/{$root->id}/replies")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $answer->id)
        ->assertJsonPath('data.0.parent_id', $root->id)
        ->assertJsonPath('data.0.reply_to', null);
});

it('removes all comments when their post is deleted', function () {
    $post = Post::factory()->create();
    $root = Comment::factory()->for($post)->create();
    $reply = Comment::factory()->replyTo($root)->create();
    Comment::factory()->replyTo($reply)->create();

    Sanctum::actingAs($post->user);

    $this->deleteJson("/api/v1/posts/{$post->id}")->assertNoContent();

    $this->assertDatabaseCount('comments', 0);
});