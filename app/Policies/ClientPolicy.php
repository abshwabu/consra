<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantAndPermission;

class ClientPolicy
{
    use ChecksTenantAndPermission;

    public function viewAny(User $user): bool
    {
        return $user->can('clients.view');
    }

    public function view(User $user, Client $client): bool
    {
        return $this->canInCompany($user, 'clients.view', $client);
    }

    public function create(User $user): bool
    {
        return $user->can('clients.create');
    }

    public function update(User $user, Client $client): bool
    {
        return $this->canInCompany($user, 'clients.update', $client);
    }

    public function delete(User $user, Client $client): bool
    {
        return $this->canInCompany($user, 'clients.delete', $client);
    }
}
