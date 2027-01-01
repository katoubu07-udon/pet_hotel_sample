<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReservationCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_follow_the_mobile_reservation_link_to_login(): void
    {
        $this->get('/reservations/create')->assertRedirect(route('login'));
        $this->post(route('reservations.confirm'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertOk()
            ->assertSee('href="'.route('reservations.create').'" class="mobile-nav-link mobile-nav-reservation"', false);
    }

    public function test_member_can_preview_reservation_inputs_with_only_eligible_options(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $owner->pets()->create(['name' => '削除済みペット'])->delete();
        $other->pets()->create(['name' => '他会員のペット']);
        $menu = Menu::create(['name' => '個室ステイ', 'type' => 'hotel', 'price' => 4800]);
        Menu::create(['name' => '非公開コース', 'type' => 'trimming', 'price' => 6500, 'is_active' => false]);

        $this->actingAs($owner)->get(route('home'))->assertOk()
            ->assertSee('予約する')->assertSee('href="'.route('reservations.create').'"', false);
        $this->get(route('reservations.create'))->assertOk()
            ->assertSee('<option value="'.$pet->id.'" >ポチ</option>', false)
            ->assertSee('data-requires-pickup', false)
            ->assertSee('value="'.$menu->id.'" >個室ステイ（4,800円／泊）</option>', false)
            ->assertSee('希望開始日時')
            ->assertSee('name="start_at_parts[date]" type="date"', false)
            ->assertSee('name="start_at_parts[hour]"', false)
            ->assertSee('name="start_at_parts[minute]"', false)
            ->assertSee('name="pickup_at_parts[minute]"', false)
            ->assertSee('内容を確認してから予約を確定できます。')
            ->assertDontSee('削除済みペット')
            ->assertDontSee('他会員のペット')
            ->assertDontSee('非公開コース');
        $this->post(route('reservations.create'))->assertMethodNotAllowed();
    }

    public function test_menu_options_show_price_and_only_positive_grooming_durations(): void
    {
        foreach ([
            ['name' => 'シャンプー＆カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6600, 'duration_minutes' => 120],
            ['name' => 'シャンプー', 'type' => Menu::TYPE_SHAMPOO, 'price' => 3500, 'duration_minutes' => 45],
            ['name' => '時間未登録コース', 'type' => Menu::TYPE_TRIMMING, 'price' => 5000, 'duration_minutes' => null],
            ['name' => '旧シャンプーコース', 'type' => Menu::TYPE_SHAMPOO, 'price' => 2500, 'duration_minutes' => 0],
        ] as $menu) {
            Menu::create($menu);
        }

        $this->actingAs(User::factory()->create())->get(route('reservations.create'))->assertOk()
            ->assertSee('>シャンプー＆カット（6,600円・120分）</option>', false)
            ->assertSee('>シャンプー（3,500円・45分）</option>', false)
            ->assertSee('>時間未登録コース（5,000円）</option>', false)
            ->assertSee('>旧シャンプーコース（2,500円）</option>', false);
    }

    public function test_member_sees_guidance_when_there_are_no_eligible_options(): void
    {
        $this->actingAs(User::factory()->create())->get(route('reservations.create'))->assertOk()
            ->assertSee('登録済みのペットがいません')
            ->assertSee('href="'.route('pets.create').'"', false)
            ->assertSee('現在選べるメニューはありません')
            ->assertSee('disabled aria-describedby="pet-help"', false)
            ->assertSee('disabled aria-describedby="menu-help"', false);
    }

    public function test_past_and_current_japan_times_are_rejected_and_inputs_are_restored(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 01:15:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => '個室ステイ', 'type' => 'hotel', 'price' => 4800]);

        $this->actingAs($owner)->get(route('reservations.create'))->assertSee('min="2027-01-11"', false);
        foreach (['2027-01-10T20:55', '2027-01-11T10:10', '2027-01-11T10:15'] as $startAt) {
            $this->post(route('reservations.confirm'), [
                'pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => $startAt,
            ])->assertRedirect(route('reservations.create'))
                ->assertSessionHasErrors(['start_at' => '予約日時は現在より後の日時を選んでください。'])
                ->assertSessionHasInput('pet_id', $pet->id)
                ->assertSessionHasInput('menu_id', $menu->id)
                ->assertSessionHasInput('start_at', $startAt);
        }
        $this->get(route('reservations.create'))->assertOk()
            ->assertSee('value="'.$pet->id.'" selected>ポチ', false)
            ->assertSee('value="'.$menu->id.'" selected>個室ステイ（4,800円／泊）</option>', false)
            ->assertSee('value="2027-01-11"', false)
            ->assertSee('value="10" selected>10', false)
            ->assertSee('value="15" selected>15', false);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_future_japan_time_shows_confirmation_without_saving(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:15:59', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => '個室ステイ', 'type' => 'hotel', 'price' => 4800]);

        $this->actingAs($owner)->post(route('reservations.confirm'), [
            'pet_id' => $pet->id, 'menu_id' => $menu->id,
            'start_at_parts' => ['date' => '2027-01-11', 'hour' => '10', 'minute' => '05'],
            'pickup_at_parts' => ['date' => '2027-01-12', 'hour' => '11', 'minute' => '05'],
        ])->assertOk()->assertSee('予約内容の確認')->assertSee('ポチ')->assertSee('個室ステイ')
            ->assertSeeInOrder(['預け入れ予定日時', '2027年01月11日 10:05', 'お迎え予定日時', '2027年01月12日 11:05'])
            ->assertSee('入力画面に戻る');
        $this->get(route('reservations.create'))->assertOk()
            ->assertSee('value="'.$menu->id.'" selected>個室ステイ（4,800円／泊）</option>', false)
            ->assertSeeInOrder([
                'value="2027-01-11"', 'value="10" selected>10', 'value="05" selected>05',
                'value="2027-01-12"', 'value="11" selected>11', 'value="05" selected>05',
            ], false);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_hotel_pickup_is_required_and_must_be_on_a_later_japan_calendar_day(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:15:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => '個室ステイ', 'type' => 'hotel', 'price' => 4800]);
        $data = ['pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T15:00'];

        $this->actingAs($owner)->post(route('reservations.confirm'), $data)
            ->assertRedirect(route('reservations.create'))
            ->assertSessionHasErrors(['pickup_at' => 'お迎え予定日時を入力してください。']);
        $this->post(route('reservations.confirm'), $data + [
            'pickup_at_parts' => ['date' => '2027-01-11', 'hour' => '20', 'minute' => '55'],
        ])
            ->assertRedirect(route('reservations.create'))
            ->assertSessionHasErrors(['pickup_at' => 'お迎え予定日時は預け入れ日の翌日以降を指定してください。']);
        $this->get(route('reservations.create'))->assertOk()
            ->assertSee('value="'.$menu->id.'" selected>個室ステイ', false)
            ->assertSee('data-time-first="480" data-time-last="1260"', false)
            ->assertSeeInOrder(['id="pickup_at-date"', 'value="2027-01-11"', 'value="20" selected>20', 'value="55" selected>55'], false);
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_trimming_end_uses_menu_duration_and_can_end_at_closing_time(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:15:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => 'カット', 'type' => 'trimming', 'price' => 6000, 'duration_minutes' => 120]);

        $this->actingAs($owner);
        foreach ([
            ['2027-01-11T15:00', '2027年01月11日 15:00', '2027年01月11日 17:00'],
            ['2027-01-11T18:00', '2027年01月11日 18:00', '2027年01月11日 20:00'],
        ] as [$startAt, $expectedStart, $expectedEnd]) {
            $this->post(route('reservations.confirm'), [
                'pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => $startAt,
                'duration_minutes' => 15, 'end_at' => '2027-01-13T13:00',
            ])->assertOk()->assertSeeInOrder(['開始予定日時', $expectedStart, '終了予定日時', $expectedEnd])
                ->assertDontSee('お迎え予定日時');
        }
        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_trimming_and_shampoo_require_a_positive_configured_duration(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:15:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $this->actingAs($owner);

        foreach (['trimming' => null, 'shampoo' => 0] as $type => $duration) {
            $menu = Menu::create(['name' => 'お手入れ', 'type' => $type, 'price' => 6000, 'duration_minutes' => $duration]);
            $this->post(route('reservations.confirm'), [
                'pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T15:00', 'duration_minutes' => 120,
            ])->assertRedirect(route('reservations.create'))
                ->assertSessionHasErrors(['menu_id' => '所要時間が設定されていません。別のメニューを選択してください。']);
        }
    }

    public function test_confirmation_rejects_other_members_pets_deleted_pets_and_inactive_menus(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 16:15:00', 'UTC'));
        $owner = User::factory()->create();
        $otherPet = User::factory()->create()->pets()->create(['name' => '他会員のペット']);
        $deletedPet = $owner->pets()->create(['name' => '削除済みペット']);
        $deletedPet->delete();
        $menu = Menu::create(['name' => '非公開コース', 'type' => 'trimming', 'price' => 6500, 'is_active' => false]);

        foreach ([$otherPet, $deletedPet] as $pet) {
            $this->actingAs($owner)->post(route('reservations.confirm'), [
                'pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T01:16',
            ])->assertRedirect(route('reservations.create'))->assertSessionHasErrors(['pet_id', 'menu_id']);
        }
        $this->assertDatabaseCount('reservations', 0);
    }
}
