<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminCareRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_a_backdated_record_for_a_deleted_pet_and_attribution_uses_the_authenticated_admin(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 06:00:00', 'UTC'));
        $admin = $this->admin();
        $pet = $this->pet();
        $reservation = $this->reservation($pet, Reservation::STATUS_ARRIVED);
        $otherPet = $this->pet();
        $pet->delete();
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 2];
        $params = ['pet' => $pet] + $filters;
        $url = route('admin.pets.care-records.store', $params);
        $recordPage = route('admin.pets.record', $params);
        $content = "<strong>お散歩 & 食事</strong>\n食欲あり";

        $this->actingAs($admin)->get($recordPage)->assertOk()
            ->assertSeeText('飼い主側で削除済み')->assertSeeText('表示する施術・お預かり記録はありません。')
            ->assertSee('action="'.e($url).'"', false)->assertSee('name="_token"', false);
        $this->post($url, [
            'reservation_id' => $reservation->id, 'recorded_at' => '2027-01-10T14:31', 'content' => $content,
            'created_by_user_id' => $otherPet->user_id, 'pet_id' => $otherPet->id,
        ])->assertRedirect($recordPage)->assertSessionHas('success', '施術・お預かり記録を保存しました。');

        $record = $reservation->careRecords()->sole();
        $this->assertTrue($record->createdBy->is($admin));
        $this->assertTrue($record->reservation->pet->is($pet));
        $this->assertDatabaseHas('care_records', [
            'reservation_id' => $reservation->id, 'created_by_user_id' => $admin->id,
            'recorded_at' => '2027-01-10 05:31:00', 'content' => $content,
        ]);
        $this->get($recordPage)->assertOk()->assertSeeText('施術・お預かり記録を保存しました。')
            ->assertSeeTextInOrder(['ホテル滞在', '2027/01/11 12:00', '2027/01/11 15:00', '2027/01/10 14:31', '受付担当'])
            ->assertSee($content)->assertDontSee('<strong>お散歩 & 食事</strong>', false);
    }

    public function test_guest_and_ordinary_member_cannot_write_a_care_record(): void
    {
        $pet = $this->pet();
        $reservation = $this->reservation($pet, Reservation::STATUS_ARRIVED);
        $url = route('admin.pets.care-records.store', $pet);
        $input = ['reservation_id' => $reservation->id, 'recorded_at' => '2027-01-10T12:00', 'content' => '記録'];

        $this->post($url, $input)->assertRedirect(route('login'));
        $this->actingAs($pet->user)->post($url, $input)->assertForbidden();
        $this->assertDatabaseCount('care_records', 0);
    }

    public function test_only_arrived_and_completed_reservations_for_the_displayed_pet_are_selectable_and_accepted(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 06:00:00', 'UTC'));
        $pet = $this->pet();
        $arrived = $this->reservation($pet, Reservation::STATUS_ARRIVED);
        $completed = $this->reservation($pet, Reservation::STATUS_COMPLETED);
        $confirmed = $this->reservation($pet, Reservation::STATUS_CONFIRMED);
        $cancelled = $this->reservation($pet, Reservation::STATUS_CANCELLED);
        $other = $this->reservation($this->pet(), Reservation::STATUS_ARRIVED);
        $params = ['pet' => $pet, 'day' => 'today'];
        $url = route('admin.pets.care-records.store', $params);
        $page = route('admin.pets.record', $params);

        $response = $this->actingAs($this->admin())->get($page)->assertOk()
            ->assertSee('<option value="'.$arrived->id.'"', false)
            ->assertSee('<option value="'.$completed->id.'"', false);
        foreach ([$confirmed, $cancelled, $other] as $ineligible) {
            $response->assertDontSee('<option value="'.$ineligible->id.'"', false);
            $this->post($url, [
                'reservation_id' => $ineligible->id, 'recorded_at' => '2027-01-11T15:00', 'content' => '記録', 'pet_id' => $ineligible->pet_id,
            ])->assertRedirect($page)
                ->assertSessionHasErrors(['reservation_id' => 'このペットの来店済みまたは完了の予約を選択してください。']);
        }
        $this->assertDatabaseCount('care_records', 0);

        $this->post($url, [
            'reservation_id' => $completed->id, 'recorded_at' => '2027-01-11T15:00', 'content' => str_repeat('あ', 5000),
        ])->assertRedirect($page)->assertSessionHas('success');
        $this->assertDatabaseHas('care_records', ['reservation_id' => $completed->id, 'recorded_at' => '2027-01-11 06:00:00']);
    }

    public function test_invalid_content_and_dates_are_rejected_and_the_form_restores_input(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 06:00:00', 'UTC'));
        $pet = $this->pet();
        $reservation = $this->reservation($pet, Reservation::STATUS_ARRIVED);
        $params = ['pet' => $pet, 'day' => 'today'];
        $url = route('admin.pets.care-records.store', $params);
        $input = ['reservation_id' => $reservation->id, 'recorded_at' => '2027-01-11T14:59', 'content' => "ごはん\n完食"];

        $this->actingAs($this->admin());
        foreach (['', " \t\n", "　\u{00a0}"] as $blank) {
            $this->post($url, array_replace($input, ['content' => $blank]))
                ->assertSessionHasErrors(['content' => '記録本文を入力してください。']);
        }
        $this->post($url, array_replace($input, ['content' => str_repeat('あ', 5001)]))
            ->assertSessionHasErrors(['content' => '記録本文は5000文字以内で入力してください。']);
        $this->post($url, array_replace($input, ['recorded_at' => '']))
            ->assertSessionHasErrors(['recorded_at' => '対応日時を入力してください。']);
        $this->post($url, array_replace($input, ['recorded_at' => '2027-02-30T14:59']))
            ->assertSessionHasErrors(['recorded_at' => '対応日時を正しい形式で入力してください。']);
        $this->followingRedirects()->post($url, array_replace($input, ['recorded_at' => '2027-01-11T15:01']))
            ->assertOk()->assertSeeText('対応日時は現在以前の日時を入力してください。')
            ->assertSee('<option value="'.$reservation->id.'" selected', false)
            ->assertSee('value="2027-01-11T15:01"', false)->assertSee("ごはん\n完食");
        $this->assertDatabaseCount('care_records', 0);
    }

    public function test_care_records_are_scoped_and_ordered_and_the_two_paginators_keep_their_own_page(): void
    {
        $admin = $this->admin();
        $pet = $this->pet();
        $reservation = $this->reservation($pet, Reservation::STATUS_COMPLETED);
        $other = $this->reservation($pet->user->pets()->create(['name' => 'タマ']), Reservation::STATUS_ARRIVED);
        $other->careRecords()->create([
            'created_by_user_id' => $admin->id, 'recorded_at' => '2027-01-12 00:00:00', 'content' => '別のペットの記録',
        ]);
        for ($i = 1; $i <= 12; $i++) {
            $reservation->careRecords()->create([
                'created_by_user_id' => $admin->id, 'recorded_at' => $i === 1 ? '2027-01-11 05:00:00' : '2027-01-10 05:00:00',
                'content' => '記録'.$i.'番',
            ]);
            if ($i <= 10) {
                $this->reservation($pet, Reservation::STATUS_CONFIRMED);
            }
        }
        $params = ['pet' => $pet, 'day' => 'custom', 'date' => '2027-01-11', 'page' => 3];
        $this->actingAs($admin)->get(route('admin.pets.record', $params))->assertOk()
            ->assertSeeTextInOrder(['記録1番', '記録12番', '記録11番', '記録4番'])
            ->assertDontSeeText('記録3番')->assertDontSeeText('別のペットの記録')
            ->assertSee('href="'.e(route('admin.pets.record', $params + ['care_page' => 2])).'"', false)
            ->assertSee('href="'.e(route('admin.pets.record', $params + ['history_page' => 2])).'"', false);
        $this->get(route('admin.pets.record', $params + ['care_page' => 2, 'history_page' => 2]))->assertOk()
            ->assertSeeTextInOrder(['記録3番', '記録2番'])
            ->assertDontSeeText('記録1番')->assertDontSeeText('別のペットの記録')
            ->assertSee('href="'.e(route('admin.pets.record', $params + ['history_page' => 2, 'care_page' => 1])).'"', false)
            ->assertSee('href="'.e(route('admin.pets.record', $params + ['care_page' => 2, 'history_page' => 1])).'"', false);
    }

    private function admin(): User
    {
        return User::factory()->create(['name' => '受付担当', 'role' => 'admin']);
    }

    private function pet(): Pet
    {
        return User::factory()->create()->pets()->create(['name' => 'ポチ']);
    }

    private function reservation(Pet $pet, string $status): Reservation
    {
        $menu = Menu::create(['name' => 'ホテル滞在', 'type' => Menu::TYPE_HOTEL, 'price' => 5500]);

        return $pet->reservations()->create([
            'menu_id' => $menu->id, 'status' => $status,
            'start_at' => '2027-01-11 03:00:00', 'end_at' => '2027-01-11 06:00:00',
        ]);
    }
}
