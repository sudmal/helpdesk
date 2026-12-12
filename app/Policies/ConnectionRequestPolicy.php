<?php

namespace App\Policies;

use App\Models\ConnectionRequest;
use App\Models\User;

class ConnectionRequestPolicy
{
    public function view(User $user, ConnectionRequest $connectionRequest): bool
    {
        return $connectionRequest->territory_id === null || $this->viewInMobile($user, $connectionRequest);
    }

    public function viewInMobile(User $user, ConnectionRequest $connectionRequest): bool
    {
        return $user->isAdmin() || ($connectionRequest->territory_id !== null
            && $user->territoryScopeIds()->contains((int) $connectionRequest->territory_id));
    }
}
