<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\Profile;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use App\Http\Requests\Api\V1\UpdatePostRequest;

final class PostController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    public function index(): AnonymousResourceCollection
    {
        return PostResource::collection($this->posts->feed());
    }

    public function forProfile(Profile $profile): AnonymousResourceCollection
    {
        return PostResource::collection($this->posts->forUser($profile->user_id));
    }

    public function store(StorePostRequest $request): JsonResponse
    {
        $post = $this->posts->create($request->user(), $request->toData());

        return PostResource::make($post)->response()->setStatusCode(201);
    }

    public function show(Post $post): PostResource
    {
        return new PostResource($post->loadMissing(Post::FEED_RELATIONS));
    }

    public function destroy(Post $post): Response
    {
        $this->posts->delete($post);

        return response()->noContent();
    }

    public function update(UpdatePostRequest $request, Post $post): PostResource
    {
        return new PostResource($this->posts->update($post, $request->toData()));
    }
}