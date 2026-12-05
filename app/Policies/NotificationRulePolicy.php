<?php

namespace App\Policies;

use App\Models\NotificationRule;
use App\Models\User;

class NotificationRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('notification-rules.view');
    }

    public function view(User $user, NotificationRule $record): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return false; }
    public function update(User $user, NotificationRule $record): bool
    {
        return $user->hasRole('admin') || $user->can('notification-rules.update');
    }
    public function delete(User $user, NotificationRule $record): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
}
