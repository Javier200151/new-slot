<?php

namespace Tests\Unit;

use App\Models\ClipYearContest;
use App\Models\ClipYearNomination;
use App\Models\NotificationRule;
use App\Models\User;
use App\Policies\ClipYearContestPolicy;
use App\Policies\ClipYearNominationPolicy;
use App\Policies\NotificationRulePolicy;
use PHPUnit\Framework\TestCase;

class FilamentSpecialResourcePoliciesTest extends TestCase
{
    private function actor(bool $admin, array $permissions = []): User
    {
        $user = $this->createMock(User::class);
        $user->method('hasRole')->with('admin')->willReturn($admin);
        $user->method('can')->willReturnCallback(
            fn ($ability): bool => in_array($ability, $permissions, true)
        );
        return $user;
    }

    public function test_clip_policies_keep_existing_permissions_and_prohibited_actions(): void
    {
        $contest = new ClipYearContestPolicy();
        $nomination = new ClipYearNominationPolicy();
        $edition = new ClipYearContest();
        $candidate = new ClipYearNomination();
        foreach ([$this->actor(true), $this->actor(false, ['clip-contest.manage'])] as $user) {
            self::assertTrue($contest->viewAny($user));
            self::assertTrue($contest->create($user));
            self::assertTrue($contest->update($user, $edition));
            self::assertFalse($contest->delete($user, $edition));
            self::assertTrue($nomination->viewAny($user));
            self::assertTrue($nomination->update($user, $candidate));
            self::assertTrue($nomination->delete($user, $candidate));
            self::assertFalse($nomination->create($user));
        }
        $user = $this->actor(false);
        self::assertFalse($contest->viewAny($user));
        self::assertFalse($contest->update($user, $edition));
        self::assertFalse($nomination->viewAny($user));
        self::assertFalse($nomination->delete($user, $candidate));
    }

    public function test_notification_policies_separate_view_and_update(): void
    {
        $policy = new NotificationRulePolicy();
        $record = new NotificationRule();
        $reader = $this->actor(false, ['notification-rules.view']);
        $editor = $this->actor(false, ['notification-rules.update']);
        $admin = $this->actor(true);
        self::assertTrue($policy->viewAny($reader));
        self::assertFalse($policy->update($reader, $record));
        self::assertFalse($policy->viewAny($editor));
        self::assertTrue($policy->update($editor, $record));
        self::assertTrue($policy->viewAny($admin));
        self::assertTrue($policy->update($admin, $record));
        self::assertFalse($policy->create($admin));
        self::assertFalse($policy->delete($admin, $record));
        self::assertFalse($policy->viewAny($this->actor(false)));
        self::assertFalse($policy->update($this->actor(false), $record));
    }
}
