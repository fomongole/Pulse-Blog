<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'parent_id' => null,
            'reply_to_comment_id' => null,
            'body' => fake()->sentence(),
        ];
    }

    /**
     * State: this comment answers $target, following the same rule as the service.
     */
    public function replyTo(Comment $target): static
    {
        return $this->state(fn () => [
            'post_id' => $target->post_id,
            'parent_id' => $target->parent_id ?? $target->id,
            'reply_to_comment_id' => $target->id,
        ]);
    }
}
