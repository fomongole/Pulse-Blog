<?php

namespace App\Services;

use App\DTOs\CreateCommentData;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommentService
{
    public const int MAX_LENGTH = 1000;

    /**
     * Create a top-level comment, or a reply when $data->replyToCommentId is set.
     * The caller only says WHO is answered; the thread root is worked out here.
     *
     * @throws ValidationException
     */
    public function create(User $author, Post $post, CreateCommentData $data): Comment
    {
        $body = $this->cleanBody($data->body);

        $comment = DB::transaction(function () use ($author, $post, $data, $body): Comment {
            $parentId = null;
            $replyToId = null;

            if ($data->replyToCommentId !== null) {
                // Lock the target: if it is being deleted right now, we wait and then
                // find nothing, instead of inserting a reply that points at a ghost.
                $target = Comment::query()->lockForUpdate()->find($data->replyToCommentId);

                if ($target === null || $target->post_id !== $post->id) {
                    throw ValidationException::withMessages([
                        'reply_to_comment_id' => 'The comment you are replying to was not found on this post.',
                    ]);
                }

                // Replying to a reply stays in the same thread.
                $parentId = $target->parent_id ?? $target->id;
                $replyToId = $target->id;
            }

            return Comment::query()->forceCreate([
                'post_id' => $post->id,
                'user_id' => $author->id,
                'parent_id' => $parentId,
                'reply_to_comment_id' => $replyToId,
                'body' => $body,
            ]);
        });

        return $comment->loadThreadData();
    }

    public function update(Comment $comment, string $body): Comment
    {
        $comment->update(['body' => $this->cleanBody($body)]);

        return $comment->loadThreadData();
    }

    /**
     * The database does the rest: replies of a deleted thread root are cascaded,
     * and comments that answered a deleted reply have reply_to_comment_id set to NULL.
     */
    public function delete(Comment $comment): void
    {
        $comment->delete();
    }

    /**
     * Top-level comments of a post, newest first, each with its replies_count.
     */
    public function forPost(Post $post, int $perPage = 15): LengthAwarePaginator
    {
        return Comment::query()
            ->withThreadData()
            ->withCount('replies')
            ->where('post_id', $post->id)
            ->whereNull('parent_id')
            ->latest()->latest('id')
            ->paginate($perPage);
    }

    /**
     * Every reply in one thread, oldest first (so the conversation reads top to bottom).
     */
    public function repliesTo(Comment $root, int $perPage = 15): LengthAwarePaginator
    {
        if (! $root->isTopLevel()) {
            // Replies have no replies of their own: they all live under the thread root.
            throw (new ModelNotFoundException)->setModel(Comment::class, [$root->id]);
        }

        return Comment::query()
            ->withThreadData()
            ->where('parent_id', $root->id)
            ->oldest()->oldest('id')
            ->paginate($perPage);
    }

    /**
     * @throws ValidationException
     */
    private function cleanBody(string $body): string
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Write something before posting.']);
        }

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([
                'body' => 'A comment can have at most '.self::MAX_LENGTH.' characters.',
            ]);
        }

        return $body;
    }
}