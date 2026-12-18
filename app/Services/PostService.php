<?php

namespace App\Services;

use App\DTOs\CreatePostData;
use App\DTOs\NewPostImage;
use App\DTOs\UpdatePostData;
use App\Models\Post;
use App\Models\PostImage;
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

    // ---------- Create / delete ----------

    public function create(User $author, CreatePostData $data): Post
    {
        $body = $this->cleanText($data->body);

        $this->assertHasContent($body, count($data->images));
        $this->assertWithinImageLimit(count($data->images));

        $storedPaths = [];

        try {
            $post = DB::transaction(function () use ($author, $body, $data, &$storedPaths): Post {
                $post = $author->posts()->create(['body' => $body]);

                foreach ($data->images as $position => $image) {
                    $path = $image->file->store('posts', $this->disk());
                    $storedPaths[] = $path;

                    $post->images()->create([
                        'path' => $path,
                        'caption' => $this->cleanText($image->caption),
                        'position' => $position,
                    ]);
                }

                return $post;
            });
        } catch (Throwable $e) {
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

    // ---------- Edit ----------

    public function update(Post $post, UpdatePostData $data): Post
    {
        $body = $this->cleanText($data->body);

        return DB::transaction(function () use ($post, $body): Post {
            $locked = $this->lockPost($post);

            $this->assertHasContent($body, $this->imageCount($locked));

            $locked->update(['body' => $body]);

            return $locked->load(Post::FEED_RELATIONS);
        });
    }

    /**
     * @param  list<NewPostImage>  $images
     */
    public function addImages(Post $post, array $images): Post
    {
        $storedPaths = [];

        try {
            $locked = DB::transaction(function () use ($post, $images, &$storedPaths): Post {
                $locked = $this->lockPost($post);

                if ($images === []) {
                    throw ValidationException::withMessages(['images' => 'Add at least one image.']);
                }

                $this->assertWithinImageLimit($this->imageCount($locked) + count($images));

                $position = ($locked->images()->reorder()->max('position') ?? -1) + 1;

                foreach ($images as $image) {
                    $path = $image->file->store('posts', $this->disk());
                    $storedPaths[] = $path;

                    $locked->images()->create([
                        'path' => $path,
                        'caption' => $this->cleanText($image->caption),
                        'position' => $position++,
                    ]);
                }

                return $locked;
            });
        } catch (Throwable $e) {
            Storage::disk($this->disk())->delete($storedPaths);

            throw $e;
        }

        return $locked->load(Post::FEED_RELATIONS);
    }

    public function updateImageCaption(Post $post, PostImage $image, ?string $caption): Post
    {
        $image->update(['caption' => $this->cleanText($caption)]);

        return $post->load(Post::FEED_RELATIONS);
    }

    public function removeImage(Post $post, PostImage $image): Post
    {
        $path = $image->path;

        $locked = DB::transaction(function () use ($post, $image): Post {
            $locked = $this->lockPost($post);

            if (blank($locked->body) && $this->imageCount($locked) <= 1) {
                throw ValidationException::withMessages([
                    'images' => 'A post without text must keep at least one image.',
                ]);
            }

            $image->delete();
            $this->renumberImages($locked);

            return $locked;
        });

        // Only after the database change is committed.
        Storage::disk($this->disk())->delete($path);

        return $locked->load(Post::FEED_RELATIONS);
    }

    // ---------- Reading ----------

    public function feed(int $perPage = 15): LengthAwarePaginator
    {
        return $this->newestFirst()->paginate($perPage);
    }

    public function forUser(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return $this->newestFirst()->where('user_id', $userId)->paginate($perPage);
    }

    // ---------- Internals ----------

    private function newestFirst(): Builder
    {
        return Post::query()->withFeedData()->latest()->latest('id');
    }

    /**
     * Re-read the post with a row lock, so two simultaneous requests can't both
     * pass the "max 4 images" check, or empty out the same post together.
     */
    private function lockPost(Post $post): Post
    {
        return Post::query()->lockForUpdate()->findOrFail($post->id);
    }

    private function imageCount(Post $post): int
    {
        return $post->images()->reorder()->count();
    }

    private function renumberImages(Post $post): void
    {
        // Ascending order only ever moves an image into a slot that was just freed,
        // so the unique (post_id, position) index is never violated.
        $post->images()->get()->each(function (PostImage $image, int $index): void {
            if ($image->position !== $index) {
                $image->update(['position' => $index]);
            }
        });
    }

    private function cleanText(?string $text): ?string
    {
        return filled($text) ? trim($text) : null;
    }

    /**
     * @throws ValidationException
     */
    private function assertWithinImageLimit(int $total): void
    {
        if ($total > self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'A post can have at most '.self::MAX_IMAGES.' images.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertHasContent(?string $body, int $imageCount): void
    {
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