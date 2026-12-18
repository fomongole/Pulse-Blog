<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCommentRequest;
use App\Http\Requests\Api\V1\UpdateCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Post;
use App\Services\CommentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class CommentController extends Controller
{
    public function __construct(private readonly CommentService $comments) {}

    public function index(Post $post): AnonymousResourceCollection
    {
        return CommentResource::collection($this->comments->forPost($post));
    }

    public function replies(Comment $comment): AnonymousResourceCollection
    {
        return CommentResource::collection($this->comments->repliesTo($comment));
    }

    public function store(StoreCommentRequest $request, Post $post): JsonResponse
    {
        $comment = $this->comments->create($request->user(), $post, $request->toData());

        return CommentResource::make($comment)->response()->setStatusCode(201);
    }

    public function update(UpdateCommentRequest $request, Comment $comment): CommentResource
    {
        return new CommentResource($this->comments->update($comment, $request->body()));
    }

    public function destroy(Comment $comment): Response
    {
        $this->comments->delete($comment);

        return response()->noContent();
    }
}