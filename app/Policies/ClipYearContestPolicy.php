<?php

namespace App\Policies;

use App\Models\ClipYearContest;
use App\Models\User;

class ClipYearContestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('clip-contest.manage');
    }

    public function view(User $user, ClipYearContest $record): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->viewAny($user); }
    public function update(User $user, ClipYearContest $record): bool { return $this->viewAny($user); }
    public function delete(User $user, ClipYearContest $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
}
