<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReservationCancelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
    }

    public function test_owner_can_cancel_once_and_the_original_row_and_history_are_retained(): void
    {
        $reservation = $this->reservation();
        $owner = $reservation->pet->user;
        $reservation->pet->delete();
        $url = route('reservations.cancel', $reservation);
        $this->actingAs($owner)->get(route('reservations.index'))->assertOk()
            ->assertSee('action="'.$url.'"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSeeInOrder(['この予約をキャンセルしますか？', 'ポチ', 'カットコース', '2027年01月11日 15:00']);

        $this->post($url, ['_method' => 'PATCH'])
            ->assertRedirect(route('reservations.index'))
            ->assertSessionHas('success', '予約をキャンセルしました。');
        $this->get(route('reservations.index'))->assertOk()->assertSee('予約をキャンセルしました。')
            ->assertSee('キャンセル済み')->assertDontSee($url);
        $this->patch($url)->assertRedirect(route('reservations.index'))->assertSessionHasErrors('cancellation')
            ->assertSessionMissing('success');

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CANCELLED]);
        $this->assertDatabaseCount('reservation_status_histories', 1);
        $this->assertDatabaseHas('reservation_status_histories', [
            'reservation_id' => $reservation->id, 'changed_by_user_id' => $owner->id,
            'from_status' => Reservation::STATUS_CONFIRMED, 'to_status' => Reservation::STATUS_CANCELLED,
            'changed_at' => '2027-01-11 03:00:00',
        ]);
    }

    public function test_owner_cannot_cancel_started_arrived_or_completed_reservations(): void
    {
        foreach ([
            [Reservation::STATUS_CONFIRMED, '2027-01-11 02:55:00'],
            [Reservation::STATUS_CONFIRMED, '2027-01-11 03:00:00'],
            [Reservation::STATUS_ARRIVED, '2027-01-11 06:00:00'],
            [Reservation::STATUS_COMPLETED, '2027-01-11 06:00:00'],
        ] as [$status, $start]) {
            $reservation = $this->reservation($status, $start);
            $url = route('reservations.cancel', $reservation);
            $this->actingAs($reservation->pet->user)->get(route('reservations.index'))->assertOk()
                ->assertDontSee($url);
            $this->patch($url)->assertRedirect(route('reservations.index'))->assertSessionHasErrors('cancellation');
            $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => $status]);
        }
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_guest_is_redirected_and_other_member_cannot_cancel_even_if_pet_is_deleted(): void
    {
        $reservation = $this->reservation();
        $reservation->pet->delete();
        $url = route('reservations.cancel', $reservation);

        $this->patch($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->patch($url)->assertNotFound();
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED]);
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_history_insert_failure_rolls_back_status_change(): void
    {
        $reservation = $this->reservation();
        DB::unprepared("CREATE TEMP TRIGGER reject_reservation_history BEFORE INSERT ON reservation_status_histories
            BEGIN SELECT RAISE(ABORT, 'test history failure'); END");

        try {
            $this->actingAs($reservation->pet->user)->patch(route('reservations.cancel', $reservation))
                ->assertStatus(500)->assertSessionMissing('success');
        } finally {
            DB::unprepared('DROP TRIGGER reject_reservation_history');
        }

        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CONFIRMED]);
        $this->assertDatabaseCount('reservation_status_histories', 0);
    }

    public function test_cancelling_a_full_slot_allows_the_same_pet_to_book_it_again(): void
    {
        $reservation = $this->reservation();
        $this->actingAs($reservation->pet->user);
        $input = [
            'pet_id' => $reservation->pet_id, 'menu_id' => $reservation->menu_id, 'start_at' => '2027-01-11T15:00',
        ];
        $this->post(route('reservations.store'), $input)->assertSessionHasErrors('start_at');
        $otherPet = User::factory()->create()->pets()->create(['name' => 'タマ']);
        $this->actingAs($otherPet->user)->post(route('reservations.store'), array_replace($input, ['pet_id' => $otherPet->id]))
            ->assertSessionHasErrors(['start_at' => '希望の時間帯は満席です。']);

        $this->actingAs($reservation->pet->user)->patch(route('reservations.cancel', $reservation))->assertSessionHas('success');
        $this->post(route('reservations.store'), $input)->assertSessionHas('success', '予約が確定しました。');
        $this->assertDatabaseCount('reservations', 2);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'status' => Reservation::STATUS_CANCELLED]);
    }

    private function reservation(string $status = Reservation::STATUS_CONFIRMED, string $start = '2027-01-11 06:00:00'): Reservation
    {
        $pet = User::factory()->create()->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => 'カットコース', 'type' => 'trimming', 'price' => 6000, 'capacity' => 1, 'duration_minutes' => 120]);

        return $pet->reservations()->create([
            'menu_id' => $menu->id, 'start_at' => $start, 'end_at' => '2027-01-11 08:00:00', 'status' => $status,
        ]);
    }
}
