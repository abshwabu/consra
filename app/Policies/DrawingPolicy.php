<?php

namespace App\Policies;

use App\Models\Drawing;
use App\Models\User;

class DrawingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('documents.view');
    }

    public function view(User $user, Drawing $drawing): bool
    {
        return $user->company_id === $drawing->company_id && $user->can('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->can('documents.manage');
    }

    public function update(User $user, Drawing $drawing): bool
    {
        return $user->company_id === $drawing->company_id && $user->can('documents.manage');
    }

    public function delete(User $user, Drawing $drawing): bool
    {
        return $user->company_id === $drawing->company_id && $user->can('documents.manage');
    }
}
