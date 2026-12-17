<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateAvatarRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\Profile;
use App\Services\ProfileService;

final class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function show(Profile $profile): ProfileResource
    {
        return new ProfileResource($profile->load('user'));
    }

    public function update(UpdateProfileRequest $request, Profile $profile): ProfileResource
    {
        $profile = $this->profiles->update($profile, $request->toData());

        return new ProfileResource($profile->load('user'));
    }

    public function updateAvatar(UpdateAvatarRequest $request, Profile $profile): ProfileResource
    {
        $profile = $this->profiles->replaceAvatar($profile, $request->avatar());

        return new ProfileResource($profile->load('user'));
    }

    public function destroyAvatar(Profile $profile): ProfileResource
    {
        $profile = $this->profiles->removeAvatar($profile);

        return new ProfileResource($profile->load('user'));
    }
}