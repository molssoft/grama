<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Counterparty;
use App\Models\User;

class CounterpartyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Counterparty $counterparty): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionInCurrentCompany(Permission::EditCounterparties);
    }

    public function update(User $user, Counterparty $counterparty): bool
    {
        return $user->hasPermissionInCurrentCompany(Permission::EditCounterparties);
    }

    public function delete(User $user, Counterparty $counterparty): bool
    {
        return $user->hasPermissionInCurrentCompany(Permission::EditCounterparties);
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasPermissionInCurrentCompany(Permission::EditCounterparties);
    }
}
