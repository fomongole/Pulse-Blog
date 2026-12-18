<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AddPostImagesRequest;
use App\Http\Requests\Api\V1\UpdatePostImageRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use App\Models\PostImage;
use App\Services\PostService;
use Illuminate\Http\JsonResponse;

final class PostImageController extends Controller
{
    public function __construct(private readonly PostService $posts) {}

    public function store(AddPostImagesRequest $request, Post $post): JsonResponse
    {
        $post = $this->posts->addImages($post, $request->toImages());

        return PostResource::make($post)->response()->setStatusCode(201);
    }

    public function update(UpdatePostImageRequest $request, Post $post, PostImage $image): PostResource
    {
        return new PostResource(
            $this->posts->updateImageCaption($post, $image, $request->caption())
        );
    }

    public function destroy(Post $post, PostImage $image): PostResource
    {
        return new PostResource($this->posts->removeImage($post, $image));
    }
}