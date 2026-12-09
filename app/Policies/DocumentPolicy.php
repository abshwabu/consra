<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('documents.view');
    }

    public function view(User $user, Document $document): bool
    {
        if ($user->company_id !== $document->company_id) {
            return false;
        }

        if ($document->folder !== null) {
            return app(DocumentService::class)->canUserAccessFolder($user, $document->folder, 'view');
        }

        return $user->can('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->can('documents.manage');
    }

    public function update(User $user, Document $document): bool
    {
        if ($user->company_id !== $document->company_id) {
            return false;
        }

        if ($document->folder !== null) {
            return app(DocumentService::class)->canUserAccessFolder($user, $document->folder, 'edit');
        }

        return $user->can('documents.manage');
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->company_id === $document->company_id && $user->can('documents.manage');
    }
}
