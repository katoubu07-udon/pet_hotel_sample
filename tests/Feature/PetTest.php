<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PetTest extends TestCase
{
    // テスト専用のSQLiteを使用する
    use RefreshDatabase;

    public function test_owner_can_soft_delete_pet_without_removing_photo_reservation_or_history(): void
    {
        Storage::fake('local');
        $photoPath = 'pet-photos/original.jpg';
        Storage::disk('local')->put($photoPath, 'photo');
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ', 'photo_path' => $photoPath]);
        $menu = Menu::create(['name' => 'ホテル', 'type' => 'hotel', 'price' => 3000]);
        $reservation = $pet->reservations()->create([
            'menu_id' => $menu->id, 'start_at' => '2027-01-01 10:00:00',
            'end_at' => '2027-01-02 10:00:00', 'status' => 'arrived',
        ]);
        $historyId = DB::table('reservation_status_histories')->insertGetId([
            'reservation_id' => $reservation->id, 'changed_by_user_id' => $owner->id,
            'from_status' => 'confirmed', 'to_status' => 'arrived', 'changed_at' => '2027-01-01 10:00:00',
        ]);

        $this->actingAs($owner)->get(route('pets.show', $pet))->assertOk()
            ->assertSee('ペットを削除')->assertSee('「ポチ」を削除します。削除後はペット一覧に表示されなくなります。')
            ->assertSee('name="_method" value="DELETE"', false);
        $this->get(route('pets.photo', $pet))->assertOk();
        $this->post(route('pets.destroy', $pet), ['_method' => 'DELETE'])
            ->assertRedirect(route('pets.index'))->assertSessionHas('success', 'ペットを削除しました。');

        $this->assertSoftDeleted($pet);
        $this->get(route('pets.index'))->assertOk()->assertSee('ペットを削除しました。')->assertDontSee('ポチ');
        foreach (['pets.show', 'pets.edit', 'pets.photo'] as $route) {
            $this->get(route($route, $pet))->assertNotFound();
        }
        $this->delete(route('pets.destroy', $pet))->assertNotFound();
        Storage::disk('local')->assertExists($photoPath);
        $this->assertDatabaseHas('reservations', ['id' => $reservation->id, 'pet_id' => $pet->id]);
        $this->assertDatabaseHas('reservation_status_histories', ['id' => $historyId, 'reservation_id' => $reservation->id]);
    }

    public function test_guest_and_other_member_cannot_delete_pet(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);

        $this->delete(route('pets.destroy', $pet))->assertRedirect(route('login'));
        $this->actingAs($other)->delete(route('pets.destroy', $pet))->assertNotFound();
        $this->assertNotSoftDeleted($pet);
    }

    public function test_guest_cannot_use_pet_pages_or_store(): void
    {
        $this->get('/pets')->assertRedirect(route('login'));
        $this->get('/pets/create')->assertRedirect(route('login'));
        $this->post('/pets', ['name' => 'ポチ'])->assertRedirect(route('login'));
        $this->assertDatabaseCount('pets', 0);
        $this->get('/')->assertDontSee('自分のペット');
    }

    public function test_pet_is_created_for_authenticated_user_using_only_validated_fields(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user)->get('/')->assertSee('自分のペット');
        $this->get('/pets/create')->assertOk()
            ->assertSeeText('ワクチン有効期限（任意）')->assertSeeText('証明書などに記載された有効期限を入力してください');
        $this->post('/pets', [
            'name' => '<ポチ>', 'breed' => '柴犬', 'gender' => 'male', 'birthday' => '2020-01-01',
            'weight' => '3.25', 'personality' => '元気', 'food' => 'ドッグフード', 'allergy' => 'なし',
            'vaccine_date' => '2020-01-01', 'vaccine_expires_at' => '2021-01-01',
            'user_id' => $other->id, 'photo_path' => 'injected.jpg',
        ])->assertRedirect(route('pets.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('pets', [
            'name' => '<ポチ>', 'user_id' => $user->id, 'photo_path' => null, 'gender' => 'male',
            'vaccine_date' => '2020-01-01 00:00:00', 'vaccine_expires_at' => '2021-01-01 00:00:00',
        ]);
        $this->get('/pets')->assertOk()->assertSee('ペットを登録しました。')->assertSee('&lt;ポチ&gt;', false)->assertSee('柴犬')->assertSee('オス')->assertSee('3.25 kg');
    }

    public function test_optional_fields_and_expiration_without_vaccination_date_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/pets', ['name' => 'タマ', 'vaccine_expires_at' => '2020-01-01'])->assertRedirect(route('pets.index'));
        $this->get('/pets')->assertSee('タマ')->assertSee('未登録');
        $this->assertDatabaseHas('pets', ['user_id' => $user->id, 'name' => 'タマ', 'vaccine_date' => null, 'vaccine_expires_at' => '2020-01-01 00:00:00']);
    }

    public function test_invalid_input_is_rejected_and_input_is_preserved(): void
    {
        $user = User::factory()->create();
        $data = [
            'name' => str_repeat('a', 101), 'breed' => str_repeat('b', 101), 'gender' => 'invalid',
            'birthday' => now()->addDay()->toDateString(), 'weight' => '1.234',
            'personality' => str_repeat('a', 2001), 'food' => str_repeat('b', 2001), 'allergy' => str_repeat('c', 2001),
            'vaccine_date' => now()->addDay()->toDateString(), 'vaccine_expires_at' => '2020-01-01',
        ];
        $this->actingAs($user)->from('/pets/create')->post('/pets', $data)
            ->assertRedirect('/pets/create')->assertSessionHasErrors(array_keys($data))->assertSessionHasInput('gender', 'invalid')->assertSessionHasInput('weight', '1.234');
        $this->assertDatabaseCount('pets', 0);
        foreach (['0', '-1', '9999.991', '10000'] as $weight) {
            $this->post('/pets', ['name' => 'ポチ', 'weight' => $weight])->assertSessionHasErrors('weight');
        }
        $this->post('/pets', [])->assertSessionHasErrors('name');
    }

    public function test_registration_rejects_an_expiration_before_vaccination_and_restores_both_dates(): void
    {
        $create = route('pets.create');
        $this->actingAs(User::factory()->create())->from($create)->followingRedirects()->post(route('pets.store'), [
            'name' => 'ポチ', 'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => '2021-02-02',
        ])->assertOk()->assertSeeText('ワクチン有効期限は接種日以降にしてください。')
            ->assertSee('name="vaccine_date" type="date" value="2021-02-03"', false)
            ->assertSee('name="vaccine_expires_at" type="date" value="2021-02-02"', false);

        $this->assertDatabaseCount('pets', 0);
    }

    public function test_list_only_contains_owners_non_deleted_pets_in_newest_order_with_pagination(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $other->pets()->create(['name' => '他人のペット']);
        $user->pets()->create(['name' => '削除済み'])->delete();
        $this->actingAs($user)->get('/pets')->assertSee('ペットはまだ登録されていません')->assertDontSee('他人のペット')->assertDontSee('削除済み');
        for ($i = 1; $i <= 11; $i++) {
            $user->pets()->create(['name' => 'ペット'.$i]);
        }
        $this->get('/pets')->assertSeeInOrder(['ペット11', 'ペット10'])->assertDontSee('ペット1</td>', false)->assertSee('pagination')->assertDontSee('他人のペット')->assertDontSee('削除済み');
        $this->get('/pets?page=2')->assertSee('ペット1</td>', false)->assertDontSee('ペット11');
    }

    public function test_owner_can_view_pet_details_and_list_link(): void
    {
        $user = User::factory()->create();
        $pet = $user->pets()->create([
            'name' => '<ポチ>', 'breed' => '柴犬', 'gender' => 'male', 'birthday' => '2020-01-01',
            'weight' => '3.25', 'personality' => '元気', 'food' => 'ドッグフード', 'allergy' => '小麦',
            'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => '2022-02-03', 'photo_path' => 'pet-photos/test.jpg',
        ]);

        $this->actingAs($user)->get(route('pets.index'))->assertOk()->assertSee(route('pets.show', $pet))->assertSee('詳細を見る');
        $this->get(route('pets.show', $pet))->assertOk()
            ->assertSee('&lt;ポチ&gt;', false)->assertSee('柴犬')->assertSee('オス')->assertSee('2020-01-01')
            ->assertSee('3.25 kg')->assertSee('元気')->assertSee('ドッグフード')->assertSee('小麦')
            ->assertSee('2021-02-03')->assertSee('2022-02-03')->assertSee(route('pets.photo', $pet))
            ->assertSee(route('pets.index'))->assertSee('ペット一覧に戻る');

        $emptyPet = $user->pets()->create(['name' => 'タマ']);
        $this->get(route('pets.show', $emptyPet))->assertOk()->assertSee('未登録')->assertSee('写真なし');
        $this->get(route('pets.create'))->assertOk()->assertSee('ペット登録');
    }

    public function test_pet_details_require_authentication_and_active_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);

        $this->get(route('pets.show', $pet))->assertRedirect(route('login'));
        $this->actingAs($other)->get(route('pets.show', $pet))->assertNotFound();
        $pet->delete();
        $this->actingAs($owner)->get(route('pets.show', $pet))->assertNotFound();
    }

    public function test_owner_can_edit_pet_without_changing_owner_or_photo_and_clear_medication_notes(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ', 'gender' => 'male', 'photo_path' => 'pet-photos/original.jpg', 'medication_notes' => '朝の薬']);

        $this->actingAs($owner)->get(route('pets.show', $pet))->assertSee(route('pets.edit', $pet));
        $this->get(route('pets.edit', $pet))->assertOk()->assertSee('value="ポチ"', false)->assertSee('朝の薬')->assertSee(route('pets.photo', $pet));
        $this->patch(route('pets.update', $pet), [
            'name' => 'タマ', 'breed' => '柴犬', 'gender' => 'female', 'birthday' => '2020-01-01',
            'weight' => '4.50', 'personality' => '元気', 'food' => 'ごはん', 'allergy' => '小麦',
            'vaccine_date' => '2021-01-01', 'vaccine_expires_at' => '2022-01-01',
            'medication_notes' => '夕方の薬', 'user_id' => $other->id, 'photo_path' => 'changed.jpg',
        ])->assertRedirect(route('pets.show', $pet))->assertSessionHas('success');
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => 'タマ', 'user_id' => $owner->id, 'photo_path' => 'pet-photos/original.jpg', 'medication_notes' => '夕方の薬']);
        $this->get(route('pets.show', $pet))->assertSee('ペット情報を更新しました。')->assertSee('夕方の薬');
        $this->patch(route('pets.update', $pet), ['name' => 'タマ', 'medication_notes' => ''])->assertRedirect(route('pets.show', $pet));
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'medication_notes' => null]);
        $this->get(route('pets.show', $pet))->assertSee('投薬メモ')->assertSee('未登録');
    }

    public function test_invalid_update_restores_input_and_does_not_change_saved_values(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => '元の名前', 'medication_notes' => '元のメモ']);
        $this->actingAs($owner)->from(route('pets.edit', $pet))->patch(route('pets.update', $pet), [
            'name' => '送信した名前', 'weight' => '1.234', 'medication_notes' => '送信したメモ',
            'vaccine_date' => '2021-01-01', 'vaccine_expires_at' => '2020-01-01',
        ])->assertRedirect(route('pets.edit', $pet))->assertSessionHasErrors([
            'weight', 'vaccine_expires_at' => 'ワクチン有効期限は接種日以降にしてください。',
        ]);
        $response = $this->get(route('pets.edit', $pet));
        $response->assertSee('value="送信した名前"', false)->assertSee('送信したメモ')
            ->assertSee('name="vaccine_date" type="date" value="2021-01-01"', false)
            ->assertSee('name="vaccine_expires_at" type="date" value="2020-01-01"', false);
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => '元の名前', 'medication_notes' => '元のメモ']);
    }

    public function test_owner_can_edit_and_clear_a_past_vaccine_expiration_without_clearing_the_vaccination_date(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create([
            'name' => 'ポチ', 'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => '2022-02-03',
        ]);
        $edit = route('pets.edit', $pet);
        $update = route('pets.update', $pet);
        $show = route('pets.show', $pet);
        $this->actingAs($owner)->get($edit)->assertOk()
            ->assertSeeText('証明書などに記載された有効期限を入力してください')
            ->assertSee('name="vaccine_expires_at" type="date" value="2022-02-03"', false);

        $this->from($edit)->followingRedirects()->patch($update, [
            'name' => '', 'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => '',
        ])->assertOk()->assertSeeText('名前を入力してください。')
            ->assertSee('name="vaccine_expires_at" type="date" value=""', false);
        $this->assertSame('2022-02-03', $pet->fresh()->vaccine_expires_at->toDateString());

        $this->patch($update, ['name' => 'ポチ', 'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => '2021-02-03'])
            ->assertRedirect($show);
        $this->assertSame('2021-02-03', $pet->fresh()->vaccine_expires_at->toDateString());
        $this->patch($update, ['name' => 'ポチ', 'vaccine_date' => '2021-02-03', 'vaccine_expires_at' => ''])
            ->assertRedirect($show);
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'vaccine_date' => '2021-02-03 00:00:00', 'vaccine_expires_at' => null]);
        $this->get($show)->assertOk()->assertSeeTextInOrder(['ワクチン接種日', '2021-02-03', 'ワクチン有効期限', '期限未登録']);
    }

    public function test_edit_and_update_require_active_ownership_even_for_invalid_input(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $this->get(route('pets.edit', $pet))->assertRedirect(route('login'));
        $this->patch(route('pets.update', $pet), ['name' => '変更'])->assertRedirect(route('login'));
        $this->actingAs($other)->get(route('pets.edit', $pet))->assertNotFound();
        $this->patch(route('pets.update', $pet), ['name' => ''])->assertNotFound();
        $pet->delete();
        $this->actingAs($owner)->get(route('pets.edit', $pet))->assertNotFound();
        $this->patch(route('pets.update', $pet), ['name' => '変更'])->assertNotFound();
        $this->assertDatabaseHas('pets', ['id' => $pet->id, 'name' => 'ポチ', 'user_id' => $owner->id]);
    }
}
