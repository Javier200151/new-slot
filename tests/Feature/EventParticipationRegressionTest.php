<?php

namespace Tests\Feature;

use App\Models\RecruitmentReentryReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesEventRegressionSchema;
use Tests\TestCase;

class EventParticipationRegressionTest extends TestCase
{
    use CreatesEventRegressionSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createEventRegressionSchema();
        $this->seedBasicEventRegressionData();
        $this->insertVerifiedUser(10, 'Regression User');
        $this->insertActiveEvent();
    }

    public function test_json_registration_keeps_first_occupant_and_returns_conflict(): void
    {
        $this->insertVerifiedUser(11, 'Second User');
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertOk()->assertJsonPath('success', true);
        $this->actingAs(User::findOrFail(11))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertUnprocessable()->assertJsonValidationErrors('slot');
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'slot_key' => 'slot-alpha-1', 'user_id' => 10]);
        $this->assertDatabaseCount('event_slots', 1);
    }

    public function test_manager_swaps_two_players_under_unique_constraint_and_rejects_stale_drag(): void
    {
        $this->insertVerifiedUser(11, 'Second User');
        $this->insertVerifiedUser(12, 'Manager');
        $orbat = json_decode(DB::table('events')->where('id', 1)->value('orbat'), true);
        $orbat['groups'][0]['slots'][] = ['slot_key' => 'slot-alpha-2', 'name' => 'Fusilero 2', 'slot_type_id' => 1, 'visible' => true];
        DB::table('events')->where('id', 1)->update(['orbat' => json_encode($orbat)]);
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))->assertOk();
        $this->actingAs(User::findOrFail(11))->postJson(route('events.slots.register', [1, 'slot-alpha-2']))->assertOk();
        \Illuminate\Support\Facades\Notification::fake();
        $manager = User::findOrFail(12);
        $manager->setRelation('roles', collect([(new \App\Models\Role())->forceFill(['name' => 'admin', 'guard_name' => 'web'])]));
        $url = route('events.slots.manage', [1, 'slot-alpha-2']);
        $this->actingAs($manager)->patchJson($url, [
            'action' => 'move', 'user_id' => 10, 'expected_source_slot' => 'slot-alpha-1',
            'expected_target_user_id' => 11,
        ])->assertOk()->assertJsonPath('swapped', true);
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'slot_key' => 'slot-alpha-2', 'user_id' => 10]);
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'slot_key' => 'slot-alpha-1', 'user_id' => 11]);
        $this->assertDatabaseHas('event_slot_history', ['user_id' => 10, 'action' => 'moved', 'to_slot_key' => 'slot-alpha-2']);
        $this->assertDatabaseHas('event_slot_history', ['user_id' => 11, 'action' => 'moved', 'to_slot_key' => 'slot-alpha-1']);
        $this->patchJson($url, [
            'action' => 'move', 'user_id' => 10, 'expected_source_slot' => 'slot-alpha-1', 'expected_target_user_id' => 11,
        ])->assertUnprocessable()->assertJsonValidationErrors('slot');
        $this->assertDatabaseCount('event_slots', 2);
    }

    public function test_reservation_is_removed_when_user_takes_a_visible_slot(): void
    {
        $user = User::query()->findOrFail(10);

        $this->actingAs($user)
            ->post(route('events.reservations.store', 1))
            ->assertRedirect(route('events.show', 1) . '#reservas');

        $this->assertDatabaseHas('event_reservations', [
            'event_id' => 1,
            'user_id' => 10,
        ]);

        $this->actingAs($user)
            ->post(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertRedirect(route('events.show', 1) . '#orbat');

        $this->assertDatabaseMissing('event_reservations', [
            'event_id' => 1,
            'user_id' => 10,
        ]);

        $this->assertDatabaseHas('event_slots', [
            'event_id' => 1,
            'slot_key' => 'slot-alpha-1',
            'user_id' => 10,
            'slot_group' => 'Alpha',
        ]);

        $this->assertDatabaseHas('event_slot_history', [
            'event_id' => 1,
            'user_id' => 10,
            'action' => 'assigned',
            'from_slot_key' => '__reservation__',
            'from_slot_name' => 'Reserva',
            'to_slot_key' => 'slot-alpha-1',
        ]);
    }

    public function test_reservation_override_requires_confirmation_and_non_blank_reason_even_if_queue_is_closed(): void
    {
        $this->insertVerifiedUser(11, 'Reserved User');
        $this->actingAs(User::findOrFail(11))->postJson(route('events.reservations.store', 1))->assertOk();
        // A queue created while the ORBAT was full may remain after a vacancy opens.
        DB::table('events')->where('id', 1)->update(['reservations_enabled' => false]);
        $url = route('events.slots.register', [1, 'slot-alpha-1']);
        $this->actingAs(User::findOrFail(10))->postJson($url)->assertUnprocessable()
            ->assertJsonValidationErrors('reservation_reason');
        $this->postJson($url, ['reservation_override' => true, 'reservation_reason' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors('reservation_reason');
        $this->postJson($url, ['reservation_reason' => 'Puedo cubrir el puesto.'])
            ->assertUnprocessable()->assertJsonValidationErrors('reservation_reason');
        $this->assertDatabaseCount('event_slots', 0);
        $this->assertDatabaseCount('event_comments', 0);
        $this->postJson($url, ['reservation_override' => true, 'reservation_reason' => 'Puedo cubrir el puesto.'])->assertOk();
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'user_id' => 10, 'slot_key' => 'slot-alpha-1']);
        $this->assertDatabaseHas('event_reservations', ['event_id' => 1, 'user_id' => 11]);
        $this->assertDatabaseHas('event_comments', ['event_id' => 1, 'user_id' => 10,
            'comment' => 'Se apuntó a Alpha · Fusilero 1 pese a haber personas en reserva. Motivo: Puedo cubrir el puesto.']);
        $this->postJson($url)->assertOk(); // retry cannot create a second comment
        $this->assertDatabaseCount('event_comments', 1);
    }

    public function test_reservation_join_and_leave_history_is_idempotent_and_not_participation(): void
    {
        $this->actingAs(User::findOrFail(10));
        $url = route('events.reservations.store', 1);
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('event_slot_history', 1);
        $this->assertDatabaseHas('event_slot_history', ['event_id' => 1, 'user_id' => 10,
            'action' => 'reserved', 'to_slot_key' => '__reservation__', 'to_slot_name' => 'Reserva', 'event_slot_id' => null]);
        DB::table('events')->where('id', 1)->update(['date' => now()->subDay()]);
        $this->assertSame(0, app(\App\Services\RecruitmentParticipationService::class)
            ->countPlayedEvents(10, now()->subWeek(), now()));
        $this->deleteJson($url)->assertOk();
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('event_slot_history', 2);
        $this->assertDatabaseHas('event_slot_history', ['event_id' => 1, 'user_id' => 10,
            'action' => 'unreserved', 'from_slot_key' => '__reservation__', 'from_slot_name' => 'Reserva']);
        $this->assertDatabaseCount('event_reservations', 0);
    }

    public function test_orbat_manager_can_move_both_ways_and_stale_or_unauthorized_requests_do_not_mutate(): void
    {
        $this->insertVerifiedUser(12, 'Manager');
        $user = User::findOrFail(10);
        $this->actingAs($user)->postJson(route('events.slots.register', [1, 'slot-alpha-1']))->assertOk();
        $reserveUrl = route('events.slots.manage', [1, '__reservation__']);
        $payload = ['action' => 'move', 'user_id' => 10, 'expected_source_slot' => 'slot-alpha-1'];
        // The minimal event fixture normally omits permission tables; exercise real permission denial.
        (require database_path('migrations/2026_06_23_141038_create_permission_tables.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->patchJson($reserveUrl, $payload)->assertForbidden();
        \Illuminate\Support\Facades\Notification::fake();
        $manager = User::findOrFail(12);
        $manager->setRelation('roles', collect([(new \App\Models\Role())->forceFill(['name' => 'admin', 'guard_name' => 'web'])]));
        $this->actingAs($manager)->patchJson($reserveUrl, [...$payload, 'expected_source_slot' => 'stale'])
            ->assertUnprocessable()->assertJsonValidationErrors('slot');
        // A manager can explicitly move to reserve even with a free slot and automatic queue closure.
        DB::table('events')->where('id', 1)->update(['reservations_enabled' => false]);
        $this->patchJson($reserveUrl, $payload)->assertOk();
        $this->assertDatabaseCount('event_slots', 0);
        $this->assertDatabaseHas('event_reservations', ['event_id' => 1, 'user_id' => 10, 'created_by' => 12]);
        $this->assertDatabaseHas('event_slot_history', ['event_id' => 1, 'user_id' => 10, 'action' => 'reserved',
            'from_slot_key' => 'slot-alpha-1', 'to_slot_key' => '__reservation__', 'changed_by_user_id' => 12]);
        DB::table('events')->where('id', 1)->update(['date' => now()->subDay()]);
        $this->assertSame(0, app(\App\Services\RecruitmentParticipationService::class)
            ->countPlayedEvents(10, now()->subWeek(), now()));
        $url = route('events.slots.manage', [1, 'slot-alpha-1']);
        $promote = ['action' => 'assign', 'assignee_type' => 'user', 'assignee_id' => 10,
            'expected_source_slot' => '__reservation__', 'expected_target_user_id' => null, 'expected_target_ally_id' => null];
        $this->patchJson($url, $promote)->assertOk();
        $this->assertDatabaseCount('event_reservations', 0);
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'user_id' => 10, 'slot_key' => 'slot-alpha-1']);
        $this->assertDatabaseHas('event_slot_history', ['event_id' => 1, 'user_id' => 10, 'action' => 'assigned',
            'from_slot_key' => '__reservation__', 'from_slot_name' => 'Reserva', 'to_slot_key' => 'slot-alpha-1', 'changed_by_user_id' => 12]);
        $this->patchJson($url, $promote)->assertUnprocessable();
        $this->assertDatabaseCount('event_slot_history', 3);
    }

    public function test_drag_from_reserve_rejects_stale_membership_and_occupied_destination(): void
    {
        $this->insertVerifiedUser(11, 'Reserve Member');
        $this->insertVerifiedUser(12, 'Manager');
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))->assertOk();
        $this->actingAs(User::findOrFail(11))->postJson(route('events.reservations.store', 1))->assertOk();
        $manager = User::findOrFail(12);
        $manager->setRelation('roles', collect([(new \App\Models\Role())->forceFill(['name' => 'admin', 'guard_name' => 'web'])]));
        $url = route('events.slots.manage', [1, 'slot-alpha-1']);
        $payload = ['action' => 'assign', 'assignee_type' => 'user', 'assignee_id' => 11,
            'expected_source_slot' => '__reservation__', 'expected_target_user_id' => 10];
        $this->actingAs($manager)->patchJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseHas('event_reservations', ['event_id' => 1, 'user_id' => 11]);
        $this->actingAs(User::findOrFail(11))->deleteJson(route('events.reservations.destroy', 1))->assertOk();
        $this->actingAs(User::findOrFail(10))->deleteJson(route('events.slots.unregister', [1, 'slot-alpha-1']), ['reason' => 'No puedo asistir'])->assertOk();
        $this->actingAs($manager)->patchJson($url, [...$payload, 'expected_target_user_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('slot');
        $this->assertDatabaseCount('event_slots', 0);
    }

    public function test_manager_can_add_unassigned_member_to_reserve_once(): void
    {
        $this->insertVerifiedUser(12, 'Manager');
        $manager = User::findOrFail(12);
        $manager->setRelation('roles', collect([(new \App\Models\Role())->forceFill(['name' => 'admin', 'guard_name' => 'web'])]));
        \Illuminate\Support\Facades\Notification::fake();
        $url = route('events.slots.manage', [1, '__reservation__']);
        $payload = ['action' => 'assign', 'assignee_type' => 'user', 'assignee_id' => 10];
        $this->actingAs($manager)->patchJson($url, $payload)->assertOk();
        $this->patchJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('event_reservations', 1);
        $this->assertDatabaseCount('event_slots', 0);
        $this->assertDatabaseCount('event_slot_history', 1);
        $this->assertDatabaseHas('event_slot_history', ['user_id' => 10, 'action' => 'reserved', 'to_slot_key' => '__reservation__', 'changed_by_user_id' => 12]);
    }

    public function test_manager_reserve_assignment_rejects_disabled_type_and_occupied_member(): void
    {
        $this->insertVerifiedUser(12, 'Manager');
        $manager = User::findOrFail(12);
        $manager->setRelation('roles', collect([(new \App\Models\Role())->forceFill(['name' => 'admin', 'guard_name' => 'web'])]));
        $url = route('events.slots.manage', [1, '__reservation__']);
        $payload = ['action' => 'assign', 'assignee_type' => 'user', 'assignee_id' => 10];
        DB::table('activity_types')->where('id', 1)->update(['uses_reservations' => false]);
        $this->actingAs($manager)->patchJson($url, $payload)->assertUnprocessable();
        DB::table('activity_types')->where('id', 1)->update(['uses_reservations' => true]);
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))->assertOk();
        $this->actingAs($manager)->patchJson($url, $payload)->assertUnprocessable();
        $this->assertDatabaseCount('event_reservations', 0);
        $this->assertDatabaseHas('event_slots', ['user_id' => 10, 'slot_key' => 'slot-alpha-1']);
    }

    public function test_existing_occupant_can_change_slot_without_override(): void
    {
        $this->insertVerifiedUser(11, 'Reserved User');
        $orbat = json_decode(DB::table('events')->where('id', 1)->value('orbat'), true);
        $orbat['groups'][0]['slots'][] = ['slot_key' => 'slot-alpha-2', 'name' => 'Fusilero 2', 'slot_type_id' => 1, 'visible' => true];
        DB::table('events')->where('id', 1)->update(['orbat' => json_encode($orbat)]);
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-1']))->assertOk();
        $this->actingAs(User::findOrFail(11))->postJson(route('events.reservations.store', 1))->assertOk();
        $this->actingAs(User::findOrFail(10))->postJson(route('events.slots.register', [1, 'slot-alpha-2']))->assertOk();
        $this->assertDatabaseHas('event_slots', ['event_id' => 1, 'user_id' => 10, 'slot_key' => 'slot-alpha-2']);
        $this->assertDatabaseCount('event_comments', 0);
    }

    public function test_twitch_activity_time_requires_streamer_to_be_assigned_to_active_event(): void
    {
        \Illuminate\Support\Facades\Cache::forget('sqa.twitch.calendar-windows.v1');
        DB::table('events')->where('id', 1)->update([
            'date' => now()->subMinutes(20),
            'end_date' => now()->addMinutes(100),
        ]);
        $streamer = new \App\Models\Streamer();
        $streamer->forceFill(['id' => 9, 'enable' => true, 'user_id' => 10]);
        $filter = app(\App\Services\TwitchArmaCategoryService::class);
        $unrelated = ['game_name' => 'Just Chatting', 'title' => 'Charlando con amigos'];

        // Un evento en horario sin inscripción NO basta para autorizar Twitch.
        $this->assertSame(
            ['allowed' => false, 'reason' => 'not_registered'],
            $filter->liveDecision($unrelated, $streamer),
        );

        DB::table('event_slots')->insert([
            'event_id' => 1, 'slot_key' => 'slot-alpha-1', 'user_id' => 10,
            'name' => 'Fusilero 1', 'slot_type_id' => 1, 'slot_group' => 'Alpha',
            'faction_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(
            ['allowed' => true, 'reason' => null],
            $filter->liveDecision($unrelated, $streamer),
        );

        // Un evento ya finalizado no habilita la excepción de horario.
        DB::table('events')->where('id', 1)->update(['event_status_id' => 2]);
        $this->assertSame(
            ['allowed' => false, 'reason' => 'not_eligible'],
            $filter->liveDecision($unrelated, $streamer),
        );
    }

    public function test_twitch_arma_category_is_still_allowed_without_orbat_assignment(): void
    {
        $filter = app(\App\Services\TwitchArmaCategoryService::class);
        $streamer = new \App\Models\Streamer();
        $streamer->forceFill(['id' => 9, 'enable' => true, 'user_id' => 10]);
        $this->assertSame(
            ['allowed' => true, 'reason' => null],
            $filter->liveDecision(['game_name' => 'Arma 3', 'title' => 'Gameplay'], $streamer),
        );
    }

    public function test_activity_type_can_block_recruit_from_slots_and_reservations(): void
    {
        DB::table('activity_types')->where('id', 1)->update([
            'participation_status_ids' => json_encode([1]),
        ]);
        $recruit = User::query()->findOrFail(10);
        DB::table('users')->where('id', 10)->update(['status_id' => 2]);
        $recruit->refresh();

        $this->actingAs($recruit)
            ->from(route('events.show', 1))
            ->post(route('events.reservations.store', 1))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('reservation');

        $this->actingAs($recruit)
            ->from(route('events.show', 1))
            ->post(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('event_reservations', 0);
        $this->assertDatabaseCount('event_slots', 0);
    }

    public function test_pending_reserve_retutoring_blocks_every_new_event_participation(): void
    {
        DB::table('recruitment_reentry_reviews')->insert([
            'user_id' => 10,
            'pending_user_id' => 10,
            'previous_period_id' => null,
            'review_type' => RecruitmentReentryReview::TYPE_RESERVE_TO_ACTIVE,
            'detected_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->findOrFail(10);

        $this->actingAs($user)
            ->from(route('events.show', 1))
            ->post(route('events.reservations.store', 1))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('reservation');

        $this->actingAs($user)
            ->from(route('events.show', 1))
            ->post(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('event_reservations', 0);
        $this->assertDatabaseCount('event_slots', 0);
    }

    public function test_active_roulette_room_locks_reservations_and_orbat_registration(): void
    {
        DB::table('community_roulette_rooms')->insert([
            'event_id' => 1,
            'target_slot_key' => 'slot-alpha-1',
            'target_slot_name' => 'Fusilero 1',
            'target_slot_type_id' => 1,
            'target_slot_group' => 'Alpha',
            'target_faction_id' => 1,
            'created_by' => 10,
            'status' => 'active',
            'active_key' => 1,
            'expires_at' => now()->addMinutes(20),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->findOrFail(10);

        $this->getJson(route('events.roulette-lock-state', 1))
            ->assertOk()
            ->assertJsonPath('locked', true)
            ->assertJsonPath('room_id', 1);

        $this->actingAs($user)
            ->from(route('events.show', 1))
            ->post(route('events.reservations.store', 1))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('slot');

        $this->actingAs($user)
            ->from(route('events.show', 1))
            ->post(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('event_reservations', 0);
        $this->assertDatabaseCount('event_slots', 0);
    }

    public function test_hidden_orbat_slot_cannot_be_registered_even_if_the_key_is_known(): void
    {
        $orbat = json_decode((string) DB::table('events')->where('id', 1)->value('orbat'), true);
        $orbat['groups'][0]['slots'][0]['visible'] = false;

        DB::table('events')->where('id', 1)->update([
            'orbat' => json_encode($orbat),
        ]);

        $user = User::query()->findOrFail(10);

        $this->actingAs($user)
            ->from(route('events.show', 1))
            ->post(route('events.slots.register', [1, 'slot-alpha-1']))
            ->assertRedirect(route('events.show', 1))
            ->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('event_slots', 0);
    }
}
