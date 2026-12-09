<?php

namespace App\Models\Concerns;

use App\Models\Comment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

trait HasComments
{
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->latest();
    }

    public function addComment(
        string $body,
        string $type = 'comment',
        ?int $parentId = null,
        array $meta = [],
        ?int $userId = null,
    ): Comment {
        return $this->comments()->create([
            'company_id' => $this->company_id ?? Auth::user()?->company_id,
            'user_id' => $userId ?? Auth::id(),
            'parent_id' => $parentId,
            'type' => $type,
            'body' => $body,
            'meta' => $meta,
        ]);
    }

    public function logActivity(string $body, array $meta = [], ?int $userId = null): Comment
    {
        return $this->addComment($body, 'activity', null, $meta, $userId);
    }
}
