<?php
namespace App\Policies;
use App\Models\StatisticBadge;
use App\Models\User;
class StatisticBadgePolicy
{
    public function viewAny(User $user): bool { return $user->hasRole('admin'); }
    public function view(User $user, StatisticBadge $badge): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->viewAny($user); }
    public function update(User $user, StatisticBadge $badge): bool { return $this->viewAny($user); }
    public function delete(User $user, StatisticBadge $badge): bool { return false; }
    public function deleteAny(User $user): bool { return false; }
}
