<?php

namespace App\Services;

use App\DTOs\CreatePostData;
use App\Models\Post;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PostService
{
    public const int MAX_IMAGES = 4;

    public function create(User $author, CreatePostData $data): Post
    {
        $this->assertPostIsValid($data->body, count($data->images));

        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($author, $data, &$storedPaths): Post {
                $post = $author->posts()->create(['body' => $data->body]);

                foreach ($data->images as $position => $image) {
                    $path = $image->file->store('posts', $this->disk());
                    $storedPaths[] = $path;

                    $post->images()->create([
                        'path' => $path,
                        'caption' => $image->caption,
                        'position' => $position,
                    ]);
                }

                return $post;
            });
        } catch (Throwable $e) {
            // The database rolled back, but files already written would be orphaned.
            Storage::disk($this->disk())->delete($storedPaths);

            throw $e;
        }

        return $post->load(Post::FEED_RELATIONS);
    }

    public function delete(Post $post): void
    {
        $paths = $post->images()->pluck('path')->all();

        $post->delete();   // image rows go with it (ON DELETE CASCADE)

        Storage::disk($this->disk())->delete($paths);
    }

    public function feed(int $perPage = 15): LengthAwarePaginator
    {
        return $this->newestFirst()->paginate($perPage);
    }

    public function forUser(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->newestFirst()->where('user_id', $userId)->paginate($perPage);
    }

    private function newestFirst(): Builder
    {
        // "id" breaks ties between posts created in the same second.
        return Post::query()->withFeedData()->latest()->latest('id');
    }

    /**
     * @throws ValidationException
     */
    private function assertPostIsValid(?string $body, int $imageCount): void
    {
        if ($imageCount > self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'A post can have at most '.self::MAX_IMAGES.' images.',
            ]);
        }

        if (blank($body) && $imageCount === 0) {
            throw ValidationException::withMessages([
                'body' => 'A post needs some text or at least one image.',
            ]);
        }
    }

    private function disk(): string
    {
        return config('pulse.media_disk');
    }
}