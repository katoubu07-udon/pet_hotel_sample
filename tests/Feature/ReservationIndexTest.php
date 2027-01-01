<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_follow_the_mobile_reservation_index_link_to_login(): void
    {
        $this->get('/reservations')->assertRedirect(route('login'));
        $this->get(route('home'))->assertOk()->assertSee('自分の予約')
            ->assertSee('href="'.route('reservations.index').'" class="mobile-nav-link"', false);
    }

    public function test_only_owner_sees_reservations_including_deleted_pets_and_cancelled_reservations(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => '飼い主のポチ']);
        $deletedPet = $owner->pets()->create(['name' => '削除済みのタマ', 'photo_path' => 'pet-photos/test.jpg']);
        $otherPet = $other->pets()->create(['name' => '他会員のペット']);
        $menu = Menu::create(['name' => 'ホテルコース', 'type' => 'hotel', 'price' => 4800, 'is_active' => false]);

        $this->reservation($pet, $menu, '2027-01-11 06:00:00', Reservation::STATUS_CONFIRMED);
        $deletedPet->reservations()->create([
            'menu_id' => $menu->id, 'start_at' => '2027-01-12 15:00:00', 'end_at' => '2027-01-14 01:15:00',
            'pickup_at' => '2027-01-14 01:15:00', 'status' => Reservation::STATUS_CANCELLED,
        ]);
        $deletedPet->delete();
        $this->reservation($otherPet, $menu, '2027-01-11 07:00:00', Reservation::STATUS_COMPLETED);

        $this->actingAs($owner)->get(route('reservations.index'))->assertOk()
            ->assertSeeInOrder(['削除済みのタマ', 'ホテルコース', '2027年01月13日 00:00', '2027年01月14日 10:15', 'お迎え予定日時', '2027年01月14日 10:15', 'キャンセル済み', '飼い主のポチ', '予約確定'])
            ->assertDontSee('他会員のペット')
            ->assertDontSee(route('pets.show', $deletedPet))
            ->assertDontSee(route('pets.photo', $deletedPet));

        $this->actingAs($other)->get(route('reservations.index'))->assertOk()
            ->assertSee('他会員のペット')->assertSee('完了')
            ->assertDontSee('削除済みのタマ')->assertDontSee('飼い主のポチ');
    }

    public function test_empty_list_links_to_booking_and_authenticated_header_links_to_index(): void
    {
        $this->actingAs(User::factory()->create())->get(route('reservations.index'))->assertOk()
            ->assertSee('予約はまだありません。')
            ->assertSee('href="'.route('reservations.create').'"', false);
        $this->get(route('home'))->assertOk()
            ->assertSee('href="'.route('reservations.index').'"', false)->assertSee('自分の予約');
    }

    public function test_list_uses_stable_newest_first_order_across_pages(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => 'カット', 'type' => 'trimming', 'price' => 6500]);
        $oldest = $this->reservation($pet, $menu, '2027-01-10 06:00:00');
        $sameTime = collect(range(1, 10))->map(fn () => $this->reservation($pet, $menu, '2027-01-11 06:00:00'));

        $page = $this->actingAs($owner)->get(route('reservations.index'))->assertOk()
            ->assertSee('class="pagination"', false);
        $this->assertSame($sameTime->pluck('id')->reverse()->values()->all(), $page->viewData('reservations')->pluck('id')->all());
        $second = $this->get(route('reservations.index', ['page' => 2]))->assertOk();
        $this->assertSame([$oldest->id], $second->viewData('reservations')->pluck('id')->all());
    }

    private function reservation(Pet $pet, Menu $menu, string $start, string $status = Reservation::STATUS_CONFIRMED): Reservation
    {
        return $pet->reservations()->create([
            'menu_id' => $menu->id,
            'start_at' => $start,
            'end_at' => '2027-01-12 08:00:00',
            'status' => $status,
        ]);
    }
}
