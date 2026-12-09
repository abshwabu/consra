<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class AttachmentPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('attachments.view');
    }

    public function view(User $user, Attachment $attachment): bool
    {
        return $this->canInCompany($user, 'attachments.view', $attachment);
    }

    public function create(User $user): bool
    {
        return $user->can('attachments.create');
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $this->canInCompany($user, 'attachments.delete', $attachment);
    }
}
