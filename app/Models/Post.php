<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['body'])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /** Everything a post card needs, defined once. */
    public const array FEED_RELATIONS = ['user.profile', 'images'];
    public const array FEED_COUNTS = ['comments'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PostImage::class)->orderBy('position');
    }

    /**
     * Scope: eager-load what the feed needs, so listing posts never causes N+1 queries.
     */
    #[Scope]
    protected function withFeedData(Builder $query): void
    {
        $query->with(self::FEED_RELATIONS)->withCount(self::FEED_COUNTS);
    }
    
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Prepare a single post for a response (relations + counts), same data as the feed.
     */
    public function loadFeedData(): static
    {
        return $this->load(self::FEED_RELATIONS)->loadCount(self::FEED_COUNTS);
    }
    }