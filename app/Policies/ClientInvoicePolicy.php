<?php

namespace App\Policies;

use App\Models\ClientInvoice;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ClientInvoicePolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('finance.view');
    }

    public function view(User $user, ClientInvoice $invoice): bool
    {
        return $this->canInCompany($user, 'finance.view', $invoice);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.manage');
    }

    public function update(User $user, ClientInvoice $invoice): bool
    {
        return $this->canInCompany($user, 'finance.manage', $invoice);
    }
}
