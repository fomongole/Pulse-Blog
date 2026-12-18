<?php

namespace App\Models;

use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['body'])]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    /** Everything a comment card needs, defined once (same idea as Post::FEED_RELATIONS). */
    public const array THREAD_RELATIONS = ['user.profile', 'replyTo.user.profile'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The exact comment this one answers (null for top-level, or if that comment was deleted). */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_comment_id');
    }

    /** Only meaningful on a thread root: every reply in the thread. */
    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    #[Scope]
    protected function withThreadData(Builder $query): void
    {
        $query->with(self::THREAD_RELATIONS);
    }

    public function isTopLevel(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * Prepare a single comment for a response. Only thread roots get a replies count.
     */
    public function loadThreadData(): static
    {
        $this->load(self::THREAD_RELATIONS);

        if ($this->isTopLevel()) {
            $this->loadCount('replies');
        }

        return $this;
    }
}