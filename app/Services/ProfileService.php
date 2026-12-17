<?php

namespace App\Services;

use App\DTOs\UpdateProfileData;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProfileService
{
    public function createFor(User $user): Profile
    {
        return $user->profile()->create([
            'username' => $this->generateUsername($user->name),
        ]);
    }

    public function update(Profile $profile, UpdateProfileData $data): Profile
    {
        $profile->update([
            'username' => $data->username,
            'bio' => $data->bio,
        ]);

        return $profile;
    }

    public function replaceAvatar(Profile $profile, UploadedFile $file): Profile
    {
        $oldPath = $profile->avatar_path;

        $path = $file->store('avatars', $this->disk());
        $profile->update(['avatar_path' => $path]);

        // Delete the old file only after the new one is saved.
        if ($oldPath !== null) {
            Storage::disk($this->disk())->delete($oldPath);
        }

        return $profile;
    }

    public function removeAvatar(Profile $profile): Profile
    {
        if ($profile->avatar_path !== null) {
            Storage::disk($this->disk())->delete($profile->avatar_path);
            $profile->update(['avatar_path' => null]);
        }

        return $profile;
    }

    private function disk(): string
    {
        return config('pulse.media_disk');
    }

    /**
     * "Amina Nakato" becomes "amina_nakato_4821".
     */
    private function generateUsername(string $name): string
    {
        $base = Str::of($name)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->limit(20, '')
            ->toString();

        $base = $base === '' ? 'user' : $base;

        do {
            $candidate = $base.'_'.random_int(1000, 9999);
        } while (Profile::query()->where('username', $candidate)->exists());

        return $candidate;
    }
}