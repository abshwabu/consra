<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCommentRequest;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Comment::class);

        $comments = Comment::query()
            ->with(['user', 'replies.user'])
            ->whereNull('parent_id')
            ->when($request->filled('commentable_type'), fn ($q) => $q->where('commentable_type', $request->string('commentable_type')))
            ->when($request->filled('commentable_id'), fn ($q) => $q->where('commentable_id', $request->integer('commentable_id')))
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated($comments, CommentResource::class);
    }

    public function store(StoreCommentRequest $request): JsonResponse
    {
        Gate::authorize('create', Comment::class);

        $comment = Comment::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        return ApiResponse::success(new CommentResource($comment->load('user')), 'Comment posted.', 201);
    }

    public function destroy(Comment $comment): JsonResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return ApiResponse::success(message: 'Comment deleted.');
    }
}
