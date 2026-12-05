<?php

namespace App\Policies;

use App\Models\ClipYearNomination;
use App\Models\User;

class ClipYearNominationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('clip-contest.manage');
    }

    public function view(User $user, ClipYearNomination $record): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return false; }
    public function update(User $user, ClipYearNomination $record): bool { return $this->viewAny($user); }
    public function delete(User $user, ClipYearNomination $record): bool { return $this->viewAny($user); }
    public function deleteAny(User $user): bool { return false; }
}
