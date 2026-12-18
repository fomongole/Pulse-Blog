<?php

namespace App\Http\Resources;

use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Comment */
final class CommentResource extends JsonResource
{
    /**
     * `reply_to` is null for top-level comments. For a reply (parent_id not null),
     * null means the comment it answered has been deleted.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'post_id' => $this->post_id,
            'parent_id' => $this->parent_id,
            'body' => $this->body,
            'author' => new AuthorResource($this->whenLoaded('user')),
            'reply_to' => $this->whenLoaded('replyTo', fn () => [
                'comment_id' => $this->replyTo->id,
                'username' => $this->replyTo->user->profile->username,
            ]),
            'replies_count' => $this->whenCounted('replies'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}