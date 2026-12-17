<?php

namespace App\Http\Resources;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Profile */
final class ProfileResource extends JsonResource
{
    /**
     * Public data only. Never email or phone.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'username' => $this->username,
            'name' => $this->whenLoaded('user', fn () => $this->user->name),
            'bio' => $this->bio,
            'avatar_url' => $this->avatar_url,
            'joined_at' => $this->created_at,
        ];
    }
}