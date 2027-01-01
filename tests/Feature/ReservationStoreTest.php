<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReservationStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
    }

    public function test_confirmed_booking_uses_current_menu_duration_and_stores_utc(): void
    {
        $pet = $this->pet();
        $menu = $this->menu();
        $input = $this->input($pet, $menu, '2027-01-11T15:00');
        $this->actingAs($pet->user)->post(route('reservations.confirm'), $input)->assertOk()
            ->assertSee('予約を確定する')->assertSee('2027年01月11日 17:00');
        $this->assertDatabaseCount('reservations', 0);
        $menu->update(['duration_minutes' => 92]);

        $this->post(route('reservations.store'), $input + ['end_at' => '2027-01-11T23:00', 'duration_minutes' => 1, 'pickup_at' => '2027-01-12T00:00'])
            ->assertRedirect(route('reservations.create'))->assertSessionHas('success', '予約が確定しました。');
        $this->assertDatabaseHas('reservations', [
            'pet_id' => $pet->id, 'menu_id' => $menu->id, 'status' => 'confirmed',
            'start_at' => '2027-01-11 06:00:00', 'end_at' => '2027-01-11 07:32:00', 'pickup_at' => null,
        ]);
        $this->get(route('reservations.create'))->assertSee('予約が確定しました。')
            ->assertSee('class="btn btn-outline-primary">自分の予約</a>', false);
    }

    public function test_final_submission_revalidates_past_time_hotel_pickup_ownership_and_menu(): void
    {
        $pet = $this->pet();
        $menu = $this->menu('hotel');
        $input = $this->input($pet, $menu, '2027-01-11T15:00', '2027-01-12T09:00');
        $this->post(route('reservations.store'), $input)->assertRedirect(route('login'));
        $this->actingAs($pet->user)->post(route('reservations.confirm'), $input)->assertOk();
        $this->travelTo(Carbon::parse('2027-01-11 06:00:00', 'UTC'));
        $this->post(route('reservations.store'), $input)->assertSessionHasErrors('start_at');
        $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
        $this->post(route('reservations.store'), $this->input($pet, $menu, '2027-01-11T15:00', '2027-01-11T22:00'))
            ->assertSessionHasErrors('pickup_at');
        $menu->update(['is_active' => false]);
        $pet->delete();
        $this->post(route('reservations.store'), $input)->assertSessionHasErrors(['pet_id', 'menu_id']);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_confirmation_and_storage_enforce_five_minute_intervals_for_both_hotel_times(): void
    {
        $pet = $this->pet();
        $menu = $this->menu('hotel');
        $input = $this->input($pet, $menu, '2027-01-12T10:05', '2027-01-13T10:05');
        $this->actingAs($pet->user);

        foreach (['reservations.confirm', 'reservations.store'] as $route) {
            foreach (['start_at' => '2027-01-12', 'pickup_at' => '2027-01-13'] as $field => $day) {
                $this->post(route($route), array_replace($input, [$field => $day.'T10:07']))
                    ->assertRedirect(route('reservations.create'))
                    ->assertSessionHasErrors([$field => '時刻は5分刻みで選んでください。']);
                $this->post(route($route), $input + [$field.'_parts' => ['date' => $day, 'hour' => '10', 'minute' => '']])
                    ->assertRedirect(route('reservations.create'))
                    ->assertSessionHasErrors($field);
            }
        }
        $this->assertDatabaseCount('reservations', 0);
        $this->post(route('reservations.confirm'), $input)->assertOk()
            ->assertSee('2027年01月12日 10:05')->assertSee('2027年01月13日 10:05');
        $this->post(route('reservations.store'), $input)->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', [
            'start_at' => '2027-01-12 01:05:00', 'end_at' => '2027-01-13 01:05:00', 'pickup_at' => '2027-01-13 01:05:00',
        ]);
    }

    public function test_same_pet_cannot_overlap_same_service_even_across_menus_but_can_touch(): void
    {
        $pet = $this->pet();
        $menu = $this->menu();
        $shampoo = $this->menu('shampoo');
        $this->putBooking($pet, $menu, '2027-01-11T15:00', '2027-01-11T17:00');
        $this->book($pet, $shampoo, '2027-01-11T16:00')
            ->assertSessionHasErrors(['start_at' => 'このペットには同じ時間帯に同種の予約があります。']);
        $this->book($pet, $shampoo, '2027-01-11T17:00')->assertSessionHas('success');
        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_trimming_must_be_wholly_inside_overlapping_hotel_stay_in_either_order(): void
    {
        $hotel = $this->menu('hotel');
        $trim = $this->menu();
        $hotelFirst = $this->pet();
        $trimFirst = $this->pet();
        $partial = $this->pet();
        $this->book($hotelFirst, $hotel, '2027-01-11T15:00', '2027-01-12T10:00')->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', [
            'pet_id' => $hotelFirst->id, 'start_at' => '2027-01-11 06:00:00',
            'pickup_at' => '2027-01-12 01:00:00', 'end_at' => '2027-01-12 01:00:00',
        ]);
        $this->book($hotelFirst, $trim, '2027-01-12T09:00')
            ->assertSessionHasErrors(['start_at' => 'トリミングの時間全体が宿泊期間に含まれるようにしてください。']);
        $this->book($hotelFirst, $trim, '2027-01-11T15:00')->assertSessionHas('success');
        $this->book($trimFirst, $trim, '2027-01-13T15:00')->assertSessionHas('success');
        $this->book($trimFirst, $hotel, '2027-01-13T15:00', '2027-01-14T09:00')->assertSessionHas('success');
        $this->book($partial, $trim, '2027-01-15T14:00')->assertSessionHas('success');
        $this->book($partial, $hotel, '2027-01-15T15:00', '2027-01-16T09:00')
            ->assertSessionHasErrors(['start_at' => 'トリミングの時間全体が宿泊期間に含まれるようにしてください。']);
    }

    public function test_hotels_share_two_rooms_and_cancelled_bookings_do_not_count(): void
    {
        $one = $this->menu('hotel', capacity: 9);
        $two = $this->menu('hotel', capacity: 1);
        $pet = $this->pet();
        $start = '2027-01-11T15:00';
        $end = '2027-01-12T09:00';
        $this->putBooking($pet, $one, $start, $end, 'cancelled');
        $this->putBooking($this->pet(), $one, $start, $end);
        $this->book($pet, $two, $start, $end)->assertSessionHas('success');
        $this->book($this->pet(), $one, $start, $end)
            ->assertSessionHasErrors(['start_at' => '希望の時間帯は満室です。']);
        $this->assertDatabaseCount('reservations', 3);
    }

    public function test_trimming_capacity_counts_concurrent_reservations_per_menu(): void
    {
        $menu = $this->menu(capacity: 2);
        $anotherMenu = $this->menu();
        $this->putBooking($this->pet(), $menu, '2027-01-11T14:00', '2027-01-11T16:00');
        $this->putBooking($this->pet(), $menu, '2027-01-11T16:00', '2027-01-11T18:00');
        $this->putBooking($this->pet(), $anotherMenu, '2027-01-11T15:00', '2027-01-11T17:00');
        $this->book($this->pet(), $menu, '2027-01-11T15:00')->assertSessionHas('success');
        $this->book($this->pet(), $menu, '2027-01-11T15:00')
            ->assertSessionHasErrors(['start_at' => '希望の時間帯は満席です。']);
        $this->assertDatabaseCount('reservations', 4);
    }

    private function pet(): Pet
    {
        return User::factory()->create()->pets()->create(['name' => 'ポチ']);
    }

    private function menu(string $type = 'trimming', int $capacity = 1): Menu
    {
        return Menu::create([
            'name' => $type, 'type' => $type, 'price' => 6000, 'capacity' => $capacity,
            'duration_minutes' => $type === 'hotel' ? null : 120,
        ]);
    }

    private function input(Pet $pet, Menu $menu, string $start, ?string $pickup = null): array
    {
        return ['pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => $start, 'pickup_at' => $pickup];
    }

    private function book(Pet $pet, Menu $menu, string $start, ?string $pickup = null): TestResponse
    {
        return $this->actingAs($pet->user)->post(route('reservations.store'), $this->input($pet, $menu, $start, $pickup));
    }

    private function putBooking(Pet $pet, Menu $menu, string $start, string $end, string $status = 'confirmed'): void
    {
        $pet->reservations()->create([
            'menu_id' => $menu->id, 'status' => $status,
            'start_at' => Carbon::parse($start, 'Asia/Tokyo')->utc(),
            'end_at' => Carbon::parse($end, 'Asia/Tokyo')->utc(),
        ]);
    }
}
