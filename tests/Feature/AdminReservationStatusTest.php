<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminReservationStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_reservation_owner_cannot_use_the_admin_patch_route(): void
    {
        $reservation = $this->reservation();
        $url = route('admin.reservations.status.update', $reservation);
        $input = ['from_status' => 'confirmed', 'status' => 'arrived'];

        $this->patch($url, $input)->assertRedirect(route('login'));
        $this->actingAs($reservation->pet->user)->patch($url, $input)->assertForbidden();
        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_allowed_changes_record_the_admin_and_return_to_the_selected_date_and_page(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 06:30:00', 'UTC'));
        $admin = $this->admin();
        $this->actingAs($admin);
        $stay = $this->reservation();
        $cancelledStay = $this->reservation();
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 2];
        $list = route('admin.reservations.index', $filters);

        foreach ([[$stay, 'confirmed', 'arrived'], [$stay, 'arrived', 'completed'], [$cancelledStay, 'confirmed', 'cancelled']] as [$reservation, $from, $to]) {
            $url = route('admin.reservations.status.update', ['reservation' => $reservation] + $filters);
            $this->post($url, ['_method' => 'PATCH', 'from_status' => $from, 'status' => $to])
                ->assertRedirect($list)->assertSessionHas('success');
            $this->assertSame($to, $reservation->fresh()->status);
            $this->assertDatabaseHas('reservation_status_histories', [
                'reservation_id' => $reservation->id,
                'changed_by_user_id' => $admin->id,
                'from_status' => $from,
                'to_status' => $to,
                'changed_at' => '2027-01-11 06:30:00',
            ]);
        }

        $this->assertDatabaseCount('reservation_status_histories', 3);
    }

    public function test_invalid_transitions_and_invalid_payloads_do_not_change_a_reservation(): void
    {
        $this->actingAs($this->admin());

        foreach ([
            ['confirmed', 'confirmed'],
            ['confirmed', 'completed'],
            ['confirmed', 'unknown'],
            ['confirmed', ['arrived']],
            ['arrived', 'confirmed'],
            ['arrived', 'cancelled'],
            ['completed', 'arrived'],
            ['cancelled', 'confirmed'],
        ] as [$from, $to]) {
            $reservation = $this->reservation($from);
            $this->patch(route('admin.reservations.status.update', $reservation), ['from_status' => $from, 'status' => $to])
                ->assertSessionHasErrors('status');
            $this->assertSame($from, $reservation->fresh()->status);
        }

        $this->patch(route('admin.reservations.status.update', $this->reservation()), ['status' => 'arrived'])
            ->assertSessionHasErrors('from_status');
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_stale_status_returns_a_reload_message_and_duplicate_submission_keeps_one_history(): void
    {
        $reservation = $this->reservation();
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 2];
        $url = route('admin.reservations.status.update', ['reservation' => $reservation] + $filters);
        $list = route('admin.reservations.index', $filters);
        $input = ['from_status' => 'confirmed', 'status' => 'arrived'];
        $reloadMessage = '予約のステータスが変更されています。予約一覧を再読み込みし、現在の状態を確認してください。';

        $this->actingAs($this->admin())->patch($url, $input)->assertSessionHas('success');
        $this->patch($url, $input)->assertRedirect($list)->assertSessionHasErrors(['status' => $reloadMessage])
            ->assertSessionMissing('success');
        $this->actingAs($this->admin())->followingRedirects()->patch($url, array_replace($input, ['status' => 'cancelled']))
            ->assertOk()->assertSeeText($reloadMessage);

        $this->assertSame('arrived', $reservation->fresh()->status);
        $this->assertDatabaseCount('reservation_status_histories', 1);
    }

    public function test_history_insert_failure_rolls_back_the_admin_status_change(): void
    {
        $reservation = $this->reservation();
        DB::unprepared("CREATE TEMP TRIGGER reject_admin_reservation_history BEFORE INSERT ON reservation_status_histories
            BEGIN SELECT RAISE(ABORT, 'test history failure'); END");

        try {
            $this->actingAs($this->admin())->patch(route('admin.reservations.status.update', $reservation), [
                'from_status' => 'confirmed', 'status' => 'arrived',
            ])->assertStatus(500)->assertSessionMissing('success');
        } finally {
            DB::unprepared('DROP TRIGGER reject_admin_reservation_history');
        }

        $this->assertSame('confirmed', $reservation->fresh()->status);
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_list_shows_allowed_options_and_history_with_actor_and_japan_time(): void
    {
        $admin = $this->admin();
        $reservation = $this->reservation('confirmed', 'ポチ');
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 1];
        $action = route('admin.reservations.status.update', ['reservation' => $reservation] + $filters);
        $list = route('admin.reservations.index', $filters);

        $this->actingAs($admin)->get($list)->assertOk()
            ->assertSee('action="'.e($action).'"', false)
            ->assertSee('name="_token"', false)->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('name="from_status" value="confirmed"', false)
            ->assertSee('value="arrived">来店済み', false)->assertSee('value="cancelled">キャンセル済み', false)
            ->assertDontSee('value="completed">完了', false)->assertSeeText('変更履歴はありません。');

        $this->travelTo(Carbon::parse('2027-01-11 06:30:00', 'UTC'));
        $this->patch($action, ['from_status' => 'confirmed', 'status' => 'arrived'])->assertRedirect($list);
        $this->get($list)->assertOk()
            ->assertSee('<summary>変更履歴</summary>', false)
            ->assertSeeTextInOrder(['2027/01/11 15:30', '予約確定 → 来店済み', '受付担当'])
            ->assertSee('value="completed">完了', false)->assertDontSee('value="cancelled">キャンセル済み', false);

        $this->patch($action, ['from_status' => 'arrived', 'status' => 'completed'])->assertRedirect($list);
        $this->get($list)->assertOk()
            ->assertSeeTextInOrder(['来店済み → 完了', '予約確定 → 来店済み'])
            ->assertDontSee('data-reservation-status-form', false);
    }

    private function admin(): User
    {
        return User::factory()->create(['name' => '受付担当', 'role' => 'admin']);
    }

    private function reservation(string $status = 'confirmed', string $name = 'タマ'): Reservation
    {
        $pet = User::factory()->create()->pets()->create(['name' => $name]);
        $menu = Menu::create(['name' => 'ホテル', 'type' => Menu::TYPE_HOTEL, 'price' => 5500]);

        return $pet->reservations()->create([
            'menu_id' => $menu->id,
            'start_at' => '2027-01-11 06:00:00',
            'end_at' => '2027-01-12 01:00:00',
            'status' => $status,
        ]);
    }
}
