<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class CommentPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('comments.view');
    }

    public function view(User $user, Comment $comment): bool
    {
        return $this->canInCompany($user, 'comments.view', $comment);
    }

    public function create(User $user): bool
    {
        return $user->can('comments.create');
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $this->canInCompany($user, 'comments.delete', $comment);
    }
}
