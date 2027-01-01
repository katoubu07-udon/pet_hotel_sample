<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminReservationIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_reservation_index(): void
    {
        $this->get('/admin/reservations')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/reservations')->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.index'))->assertOk()
            ->assertSee('href="'.route('admin.reservations.index').'"', false);
        $this->get('/admin/reservations')->assertOk()->assertSee('予約一覧');
    }

    public function test_today_tomorrow_and_custom_date_use_japan_midnight_and_include_overlapping_stays(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:00:00', 'UTC'));
        $stay = $this->reservation('連泊のポチ', '2027-01-10 05:00:00', '2027-01-11 23:30:00', [
            'pickup_at' => '2027-01-11 23:30:00', 'status' => Reservation::STATUS_CANCELLED,
        ]);
        $stay->pet->delete();
        $this->reservation('本日のタマ', '2027-01-10 15:00:00', '2027-01-10 17:00:00');
        $this->reservation('本日零時に終了', '2027-01-10 13:00:00', '2027-01-10 15:00:00');
        $this->reservation('翌日零時に開始', '2027-01-11 15:00:00', '2027-01-11 17:00:00');
        $this->reservation('翌日零時半に開始', '2027-01-11 15:30:00', '2027-01-11 18:00:00');
        $this->reservation('指定日のハチ', '2027-01-13 01:00:00', '2027-01-13 03:00:00');

        $this->actingAs($this->admin())->get(route('admin.reservations.index'))->assertOk()
            ->assertSeeText('2027年01月11日（日本時間）')->assertSeeText('空室 1室 / 総室数 2室')
            ->assertSee('2027年01月11日の予約')
            ->assertSeeInOrder(['連泊のポチ', '飼い主：連泊のポチ', 'ホテル', '2027/01/10 14:00', '2027/01/12 08:30', '2027/01/12 08:30', 'キャンセル済み', '本日のタマ'])
            ->assertDontSee('本日零時に終了')->assertDontSee('翌日零時に開始')->assertDontSee('指定日のハチ');
        $this->get(route('admin.reservations.index', ['day' => 'tomorrow']))->assertOk()
            ->assertSeeText('2027年01月12日（日本時間）')->assertSeeText('空室 0室 / 総室数 2室')
            ->assertSee('2027年01月12日の予約')->assertSeeInOrder(['連泊のポチ', '翌日零時に開始'])
            ->assertDontSee('本日のタマ');
        $this->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-13']))->assertOk()
            ->assertSeeText('2027年01月13日（日本時間）')->assertSeeText('空室 1室 / 総室数 2室')
            ->assertSee('2027年01月13日の予約')->assertSee('指定日のハチ')->assertDontSee('連泊のポチ');
    }

    public function test_overlapping_hotel_bookings_across_menus_fill_the_hotel_including_stays_from_the_previous_day(): void
    {
        $hotel = Menu::create(['name' => 'ホテル', 'type' => Menu::TYPE_HOTEL, 'price' => 5500, 'capacity' => 9]);
        $otherHotel = Menu::create(['name' => 'ホテル別プラン', 'type' => Menu::TYPE_HOTEL, 'price' => 6500, 'capacity' => 1]);
        $this->reservation('前日からの宿泊', '2027-01-10 10:00:00', '2027-01-11 03:00:00', [
            'status' => Reservation::STATUS_ARRIVED,
        ], $hotel);
        $this->reservation('当日の宿泊', '2027-01-11 01:00:00', '2027-01-12 02:00:00', [
            'status' => Reservation::STATUS_COMPLETED,
        ], $otherHotel);

        $this->actingAs($this->admin())->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-11']))
            ->assertOk()->assertSeeText('ホテルの空室数（対象日の最少）')->assertSeeText('空室 0室 / 総室数 2室');
    }

    public function test_hotel_bookings_that_end_and_start_at_noon_leave_one_room_available(): void
    {
        // 03:00 UTC は日本時間の正午。
        $this->reservation('午前の宿泊', '2027-01-10 10:00:00', '2027-01-11 03:00:00');
        $this->reservation('午後の宿泊', '2027-01-11 03:00:00', '2027-01-12 02:00:00');

        $this->actingAs($this->admin())->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-11']))
            ->assertOk()->assertSeeText('空室 1室 / 総室数 2室');
    }

    public function test_cancelled_and_trimming_bookings_do_not_reduce_hotel_availability(): void
    {
        $trimming = Menu::create(['name' => 'トリミング', 'type' => 'trimming', 'price' => 5500, 'duration_minutes' => 120]);
        $this->reservation('確定済みの宿泊', '2027-01-11 06:00:00', '2027-01-12 02:00:00');
        $this->reservation('キャンセルされた宿泊', '2027-01-11 06:00:00', '2027-01-12 02:00:00', [
            'status' => Reservation::STATUS_CANCELLED,
        ]);
        $this->reservation('トリミングの予約', '2027-01-11 06:00:00', '2027-01-11 08:00:00', menu: $trimming);

        $this->actingAs($this->admin())->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-11']))
            ->assertOk()->assertSeeText('空室 1室 / 総室数 2室')
            ->assertSeeText('キャンセルされた宿泊')->assertSeeText('トリミングの予約');
    }

    public function test_invalid_date_shows_error_and_valid_empty_date_shows_no_reservations_message(): void
    {
        $this->actingAs($this->admin())->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-02-30']))
            ->assertOk()->assertSee('有効な日付を指定してください。')->assertDontSee('対象日の予約はありません。')
            ->assertDontSee('ホテルの空室数（対象日の最少）');
        $this->get(route('admin.reservations.index', ['day' => 'custom']))
            ->assertOk()->assertSee('日付を指定してください。');
        $this->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-02-28']))
            ->assertOk()->assertSee('2027年02月28日の予約')->assertSee('対象日の予約はありません。')
            ->assertSeeText('空室 2室 / 総室数 2室');
    }

    public function test_current_pet_count_uses_arrived_status_and_distinct_pets_across_dates_and_menus(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 06:00:00', 'UTC'));
        $trimming = Menu::create(['name' => 'トリミング', 'type' => 'trimming', 'price' => 5500, 'duration_minutes' => 120]);
        $stay = $this->reservation('お迎え待ちのポチ', '2027-01-09 06:00:00', '2027-01-10 03:00:00', [
            'status' => Reservation::STATUS_ARRIVED,
            'pickup_at' => '2027-01-10 03:00:00',
        ]);
        $stay->pet->reservations()->create([
            'menu_id' => $trimming->id,
            'status' => Reservation::STATUS_ARRIVED,
            'start_at' => '2027-01-10 01:00:00',
            'end_at' => '2027-01-10 03:00:00',
        ]);
        $stay->pet->delete();
        $this->reservation('トリミング中のタマ', '2027-01-11 05:00:00', '2027-01-11 07:00:00', [
            'status' => Reservation::STATUS_ARRIVED,
        ], $trimming);

        foreach ([Reservation::STATUS_CONFIRMED, Reservation::STATUS_COMPLETED, Reservation::STATUS_CANCELLED] as $status) {
            $this->reservation($status, '2027-01-11 05:00:00', '2027-01-11 07:00:00', ['status' => $status]);
        }

        $this->actingAs($this->admin())->get(route('admin.reservations.index'))->assertOk()
            ->assertSeeTextInOrder(['現在のお預かり', '2頭（来店済み・未完了のペット）', 'ホテルの空室数（対象日の最少）'])
            ->assertSeeText('トリミング中のタマ')->assertDontSeeText('お迎え待ちのポチ');
        $this->get(route('admin.reservations.index', ['day' => 'tomorrow']))->assertOk()
            ->assertSeeText('2頭（来店済み・未完了のペット）')->assertSeeText('対象日の予約はありません。');
        $this->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-10']))->assertOk()
            ->assertSeeText('2頭（来店済み・未完了のペット）')
            ->assertSeeText('お迎え待ちのポチ')->assertDontSeeText('トリミング中のタマ');
    }

    public function test_completing_an_arrived_reservation_reduces_the_current_pet_count(): void
    {
        $reservation = $this->reservation('ポチ', '2027-01-11 05:00:00', '2027-01-11 07:00:00', [
            'status' => Reservation::STATUS_ARRIVED,
        ]);
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 1];
        $list = route('admin.reservations.index', $filters);
        $this->actingAs($this->admin())->get($list)->assertOk()->assertSeeText('1頭（来店済み・未完了のペット）');

        $this->patch(route('admin.reservations.status.update', ['reservation' => $reservation] + $filters), [
            'from_status' => Reservation::STATUS_ARRIVED,
            'status' => Reservation::STATUS_COMPLETED,
        ])->assertRedirect($list)->assertSessionHas('success');
        $this->get($list)->assertOk()->assertSeeText('0頭（来店済み・未完了のペット）');
    }

    public function test_pagination_keeps_filter_and_stable_ascending_order(): void
    {
        $trimming = Menu::create(['name' => 'トリミング', 'type' => 'trimming', 'price' => 5500, 'duration_minutes' => 120]);
        for ($index = 1; $index <= 11; $index++) {
            $status = $index === 1 || $index === 11 ? Reservation::STATUS_ARRIVED : Reservation::STATUS_CONFIRMED;
            $this->reservation('ペット'.$index.'号', '2027-01-11 06:00:00', '2027-01-11 08:00:00', ['status' => $status], $index <= 9 ? $trimming : null);
        }

        $filters = ['day' => 'custom', 'date' => '2027-01-11'];
        $nextPage = route('admin.reservations.index', $filters + ['page' => 2]);
        $this->actingAs($this->admin())->get(route('admin.reservations.index', $filters))->assertOk()
            ->assertSee('class="pagination"', false)->assertSee($nextPage)
            ->assertSeeText('空室 0室 / 総室数 2室')
            ->assertSeeText('2頭（来店済み・未完了のペット）')
            ->assertSeeInOrder(['ペット1号', 'ペット10号'])->assertDontSee('ペット11号');
        $this->get($nextPage)->assertOk()->assertSee('2027年01月11日の予約')
            ->assertSeeText('空室 0室 / 総室数 2室')
            ->assertSeeText('2頭（来店済み・未完了のペット）')
            ->assertSee('ペット11号')->assertDontSee('ペット10号');
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        return $admin;
    }

    private function reservation(string $petName, string $start, string $end, array $extra = [], ?Menu $menu = null): Reservation
    {
        $pet = User::factory()->create(['name' => '飼い主：'.$petName])->pets()->create(['name' => $petName]);
        $menu ??= Menu::create(['name' => 'ホテル', 'type' => Menu::TYPE_HOTEL, 'price' => 5500]);

        return $pet->reservations()->create($extra + ['menu_id' => $menu->id, 'start_at' => $start, 'end_at' => $end]);
    }
}
