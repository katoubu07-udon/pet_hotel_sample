<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPetRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_view_a_pet_record(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $url = route('admin.pets.record', $pet);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSeeText('ポチのカルテ');
    }

    public function test_record_shows_escaped_profile_fields_and_a_deleted_pet_notice(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create(['name' => '<飼い主>']);
        $pet = $owner->pets()->create([
            'name' => '<ポチ>',
            'breed' => '柴犬',
            'gender' => 'male',
            'birthday' => '2021-04-05',
            'weight' => 8.5,
            'personality' => 'おだやか',
            'food' => 'ドライフード',
            'allergy' => '<鶏肉>',
            'medication_notes' => '<投薬メモの内容>',
            'vaccine_date' => '2026-07-08',
            'vaccine_expires_at' => '2027-07-08',
        ]);
        $pet->delete();

        $this->actingAs($this->admin())->get(route('admin.pets.record', $pet))->assertOk()
            ->assertSeeText('飼い主側で削除済み')
            ->assertSeeTextInOrder(['現在のペット登録情報です。', 'アレルギー：', '<鶏肉>', '投薬：', '<投薬メモの内容>',
                '<飼い主>', '<ポチ>', '柴犬', 'オス', '2021-04-05', '8.50 kg', 'おだやか', 'ドライフード', 'ワクチン接種日', '2026-07-08', '2027-07-08'])
            ->assertDontSee('<投薬メモの内容>', false)
            ->assertSeeText('写真は未登録')->assertSeeText('表示する予約履歴はありません。');
    }

    public function test_existing_vaccination_date_does_not_imply_an_expiration_on_either_detail_page(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ', 'vaccine_date' => '2021-02-03']);

        $this->actingAs($owner)->get(route('pets.show', $pet))->assertOk()
            ->assertSeeTextInOrder(['ワクチン接種日', '2021-02-03', 'ワクチン有効期限', '期限未登録']);
        $this->actingAs($this->admin())->get(route('admin.pets.record', $pet))->assertOk()
            ->assertSeeTextInOrder(['ワクチン接種日', '2021-02-03', 'ワクチン有効期限', '期限未登録']);

        $this->assertNull($pet->fresh()->vaccine_expires_at);
    }

    public function test_list_and_record_show_complete_escaped_care_notes_for_a_deleted_pet(): void
    {
        $allergy = '<strong>小麦 & 卵</strong>'."\n".str_repeat('allergy', 200).'（アレルギー末尾）';
        $medication = '<em>投薬メモ</em>'."\n".str_repeat('medication', 300).'（投薬末尾）';
        $pet = User::factory()->create()->pets()->create([
            'name' => 'ポチ', 'allergy' => $allergy, 'medication_notes' => $medication,
        ]);
        $this->book($pet, '宿泊', '2027-01-11');
        $pet->delete();

        $this->actingAs($this->admin());
        foreach ([route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-11']), route('admin.pets.record', $pet)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('pet-care-note--allergy', false)->assertSee('pet-care-note--medication', false)
                ->assertSee('bi-exclamation-triangle', false)->assertSee('bi-capsule', false)
                ->assertSeeTextInOrder(['アレルギー：', $allergy, '投薬：', $medication])
                ->assertDontSee('<strong>小麦 & 卵</strong>', false)->assertDontSee('<em>投薬メモ</em>', false);
        }
    }

    public function test_list_and_record_distinguish_missing_care_notes_and_the_literal_none(): void
    {
        $owner = User::factory()->create();
        $blank = $owner->pets()->create(['name' => 'ポチ', 'allergy' => " \n "]);
        $none = $owner->pets()->create(['name' => 'タマ', 'allergy' => 'なし', 'medication_notes' => 'なし']);
        $this->book($blank, '宿泊', '2027-01-11');
        $this->book($none, '宿泊', '2027-01-11');

        $this->actingAs($this->admin())->get(route('admin.reservations.index', ['day' => 'custom', 'date' => '2027-01-11']))
            ->assertOk()->assertSeeTextInOrder(['ポチ', 'アレルギー：未登録', '投薬：未登録', 'タマ', 'アレルギー：', 'なし', '投薬：', 'なし']);
        $this->get(route('admin.pets.record', $blank))->assertOk()
            ->assertSeeText('アレルギー：未登録')->assertSeeText('投薬：未登録')
            ->assertDontSee('pet-care-note--allergy', false)->assertDontSee('pet-care-note--medication', false);
        $this->get(route('admin.pets.record', $none))->assertOk()
            ->assertSeeTextInOrder(['現在のペット登録情報です。', 'アレルギー：', 'なし', '投薬：', 'なし'])
            ->assertDontSeeText('アレルギー：未登録')->assertDontSeeText('投薬：未登録');
    }

    public function test_history_shows_only_that_pets_bookings_in_descending_order_and_preserves_list_filters(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $otherPet = $owner->pets()->create(['name' => 'タマ']);
        for ($day = 1; $day <= 11; $day++) {
            $date = sprintf('2027-01-%02d', $day);
            $this->book($pet, "宿泊{$day}号", $date, $day === 11 ? Reservation::STATUS_CANCELLED : Reservation::STATUS_COMPLETED);
        }
        $this->book($otherPet, '別のペットの予約', '2027-01-12');
        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 2];
        $params = ['pet' => $pet] + $filters;
        $list = route('admin.reservations.index', $filters);
        $nextPage = route('admin.pets.record', $params + ['history_page' => 2]);

        $this->actingAs($this->admin())->get(route('admin.pets.record', $params))->assertOk()
            ->assertSee('href="'.e($list).'"', false)
            ->assertSee('href="'.e($nextPage).'"', false)
            ->assertSeeTextInOrder(['宿泊11号', '2027/01/11 15:00', '2027/01/11 17:00', '2027/01/11 17:30', 'キャンセル済み', '宿泊10号', '宿泊2号'])
            ->assertDontSee('<th scope="row">宿泊1号</th>', false)->assertDontSeeText('別のペットの予約');
        $this->get($nextPage)->assertOk()
            ->assertSee('href="'.e($list).'"', false)
            ->assertSee('<th scope="row">宿泊1号</th>', false)
            ->assertDontSee('<th scope="row">宿泊2号</th>', false)->assertDontSeeText('別のペットの予約');
    }

    public function test_reservation_list_links_to_deleted_pets_record_with_its_selected_date_and_page(): void
    {
        $owner = User::factory()->create();
        $otherPet = $owner->pets()->create(['name' => 'タマ']);
        for ($index = 1; $index <= 10; $index++) {
            $this->book($otherPet, '予約'.$index, '2027-01-11');
        }
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $this->book($pet, 'ポチの宿泊', '2027-01-11');
        $pet->delete();

        $filters = ['day' => 'custom', 'date' => '2027-01-11', 'page' => 2];
        $list = route('admin.reservations.index', $filters);
        $record = route('admin.pets.record', ['pet' => $pet] + $filters);
        $this->actingAs($this->admin())->get($list)->assertOk()
            ->assertSee('href="'.e($record).'"', false)->assertSee('aria-label="ポチのカルテ"', false);
        $this->get($record)->assertOk()->assertSee('href="'.e($list).'"', false)
            ->assertSeeText('飼い主側で削除済み')->assertSeeText('ポチの宿泊');
    }

    public function test_admin_photo_uses_gate_and_serves_deleted_pets_without_changing_owner_access(): void
    {
        $disk = Storage::fake('local');
        $path = $disk->putFile('pet-photos', UploadedFile::fake()->image('pet.jpg'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $path]);
        $url = route('admin.pets.photo', $pet);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->get(route('pets.photo', $pet))->assertOk();

        $pet->delete();
        $this->get(route('pets.photo', $pet))->assertNotFound();
        $this->actingAs($this->admin())->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('admin.pets.record', $pet))->assertOk()->assertSee('src="'.e($url).'"', false);

        $disk->delete($path);
        $this->get($url)->assertNotFound();
        $this->get(route('admin.pets.record', $pet))->assertOk()
            ->assertSeeText('写真を表示できません')->assertDontSee('src="'.e($url).'"', false)
            ->assertSeeText('未登録');
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function book(Pet $pet, string $menuName, string $date, string $status = Reservation::STATUS_CONFIRMED): void
    {
        $menu = Menu::create(['name' => $menuName, 'type' => Menu::TYPE_HOTEL, 'price' => 5500]);
        $pet->reservations()->create([
            'menu_id' => $menu->id,
            'status' => $status,
            'start_at' => $date.' 06:00:00',
            'end_at' => $date.' 08:00:00',
            'pickup_at' => $date.' 08:30:00',
        ]);
    }
}
