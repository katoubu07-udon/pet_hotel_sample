<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReservationHoursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-08 14:00:00', 'UTC'));
    }

    public function test_trimming_can_finish_at_closing_and_rejects_starts_outside_the_service_window(): void
    {
        [$menu, $input] = $this->booking(Menu::TYPE_TRIMMING);
        $message = 'トリミングは9:00以降に開始し、同日の20:00までに終了する時刻を選んでください。';

        foreach (['reservations.confirm', 'reservations.store'] as $route) {
            foreach (['08:55', '18:05', '23:30'] as $time) {
                $this->post(route($route), $input + ['start_at' => '2027-01-09T'.$time])
                    ->assertSessionHasErrors(['start_at' => $message]);
            }
        }
        $this->assertDatabaseCount('reservations', 0);

        $this->post(route('reservations.confirm'), $input + ['start_at' => '2027-01-09T09:00'])->assertOk();
        $booking = $input + ['start_at' => '2027-01-09T18:00'];
        $this->post(route('reservations.confirm'), $booking)->assertOk()->assertSee('2027年01月09日 20:00');
        $this->post(route('reservations.store'), $booking)->assertSessionHas('success');
        $this->assertDatabaseHas('reservations', [
            'menu_id' => $menu->id, 'start_at' => '2027-01-09 09:00:00', 'end_at' => '2027-01-09 11:00:00',
        ]);
    }

    public function test_hotel_accepts_both_endpoints_for_both_fields_and_stores_the_whole_stay(): void
    {
        [, $input] = $this->booking(Menu::TYPE_HOTEL);

        foreach ([
            ['2027-01-09T08:00', '2027-01-10T21:00', '2027-01-08 23:00:00', '2027-01-10 12:00:00'],
            ['2027-01-11T21:00', '2027-01-12T08:00', '2027-01-11 12:00:00', '2027-01-11 23:00:00'],
        ] as [$start, $pickup, $storedStart, $storedEnd]) {
            $booking = $input + ['start_at' => $start, 'pickup_at' => $pickup];
            $this->post(route('reservations.confirm'), $booking)->assertOk();
            $this->post(route('reservations.store'), $booking)->assertSessionHas('success');
            $this->assertDatabaseHas('reservations', [
                'start_at' => $storedStart, 'end_at' => $storedEnd, 'pickup_at' => $storedEnd,
            ]);
        }
        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_hotel_rejects_times_outside_the_window_on_the_appropriate_field(): void
    {
        [, $input] = $this->booking(Menu::TYPE_HOTEL);

        foreach (['reservations.confirm', 'reservations.store'] as $route) {
            foreach (['07:55', '21:05'] as $time) {
                $this->post(route($route), $input + ['start_at' => '2027-01-09T'.$time, 'pickup_at' => '2027-01-10T08:00'])
                    ->assertSessionHasErrors(['start_at' => 'お預け入れは8:00から21:00までの時刻を選んでください。'])
                    ->assertSessionDoesntHaveErrors('pickup_at');
                $this->post(route($route), $input + ['start_at' => '2027-01-09T21:00', 'pickup_at' => '2027-01-10T'.$time])
                    ->assertSessionHasErrors(['pickup_at' => 'お迎えは8:00から21:00までの時刻を選んでください。'])
                    ->assertSessionDoesntHaveErrors('start_at');
            }
        }
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_confirmation_revalidation_uses_current_duration_at_final_submission(): void
    {
        [$menu, $input] = $this->booking(Menu::TYPE_SHAMPOO);
        $input += ['start_at' => '2027-01-09T18:00', 'reservation_draft' => (string) Str::uuid()];
        $this->post(route('reservations.confirm'), $input)->assertOk()->assertSee('2027年01月09日 20:00');

        $menu->update(['duration_minutes' => 121]);
        $back = route('reservations.create', ['draft' => $input['reservation_draft']]);
        $this->post(route('reservations.store'), $input)->assertRedirect($back)->assertSessionHasErrors('start_at');
        $this->get($back)->assertOk()
            ->assertSee('data-start-first="540" data-start-last="1075"', false)
            ->assertSee('value="18" disabled hidden', false)
            ->assertDontSee('value="18" selected', false)
            ->assertSee('前の時刻は選べません。時刻を選び直してください。');
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_form_keeps_a_valid_restored_hour_but_requires_an_invalid_minute_to_be_reselected(): void
    {
        [, $input] = $this->booking(Menu::TYPE_HOTEL);
        $draft = (string) Str::uuid();
        $back = route('reservations.create', ['draft' => $draft]);
        $this->post(route('reservations.confirm'), $input + [
            'reservation_draft' => $draft,
            'start_at_parts' => ['date' => '2027-01-09', 'hour' => '08', 'minute' => '00'],
            'pickup_at_parts' => ['date' => '2027-01-10', 'hour' => '21', 'minute' => '05'],
        ])->assertRedirect($back)->assertSessionHasErrors('pickup_at');

        $this->get($back)->assertOk()
            ->assertSeeText('受付時間（日本時間・定休日なし）')
            ->assertSee('お迎えは8:00から21:00までの時刻を選んでください。')
            ->assertSeeInOrder(['id="pickup_at-hour"', 'value="21" selected', 'id="pickup_at-minute"', 'value="00">00', 'value="05" disabled hidden'], false)
            ->assertDontSee('value="05" selected', false);
    }

    private function booking(string $type): array
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create([
            'name' => 'メニュー', 'type' => $type, 'price' => 5000,
            'duration_minutes' => $type === Menu::TYPE_HOTEL ? null : 120,
        ]);
        $this->actingAs($owner);

        return [$menu, ['pet_id' => $pet->id, 'menu_id' => $menu->id]];
    }
}
