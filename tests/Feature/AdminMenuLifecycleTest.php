<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMenuLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_edit_requires_admin_and_restores_values_after_validation_errors(): void
    {
        $menu = $this->menu();
        $member = User::factory()->create();

        $this->get(route('admin.menus.edit', $menu))->assertRedirect(route('login'));
        $this->actingAs($member)->get(route('admin.menus.edit', $menu))->assertForbidden();
        $this->patch(route('admin.menus.update', $menu), [])->assertForbidden();
        $this->patch(route('admin.menus.end', $menu))->assertForbidden();
        $this->delete(route('admin.menus.destroy', $menu))->assertForbidden();

        $this->actingAs($this->admin())->from(route('admin.menus.edit', $menu))
            ->get(route('admin.menus.edit', $menu))->assertOk()
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('value="カット"', false)
            ->assertSee('value="6000"', false);

        $this->from(route('admin.menus.edit', $menu))->patch(route('admin.menus.update', $menu), [
            'name' => '送信した名前', 'type' => Menu::TYPE_TRIMMING, 'description' => '入力説明',
            'price' => '-1', 'duration_minutes' => '0', 'capacity' => '2', 'is_active' => '1',
        ])->assertRedirect(route('admin.menus.edit', $menu))
            ->assertSessionHasErrors(['price', 'duration_minutes']);

        $this->get(route('admin.menus.edit', $menu))->assertOk()
            ->assertSee('value="送信した名前"', false)
            ->assertSee('入力説明</textarea>', false)
            ->assertSee('value="-1"', false)
            ->assertSee('value="trimming" selected', false);
        $this->assertDatabaseHas('menus', ['id' => $menu->id, 'name' => 'カット', 'price' => 6000]);
    }

    public function test_admin_can_update_menu_without_rewriting_existing_reservation_dates(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = $this->menu();
        $reservation = $pet->reservations()->create([
            'menu_id' => $menu->id,
            'start_at' => '2027-02-01 01:00:00',
            'end_at' => '2027-02-01 02:30:00',
            'pickup_at' => null,
            'status' => 'cancelled',
        ]);

        $this->actingAs($admin)->patch(route('admin.menus.update', $menu), [
            'name' => '新しいカット', 'type' => Menu::TYPE_TRIMMING, 'description' => '更新説明',
            'price' => '7000', 'duration_minutes' => '45', 'capacity' => '2', 'is_active' => '0',
        ])->assertRedirect(route('admin.menus.index'))->assertSessionHas('success', 'メニューを更新しました。');

        $this->assertDatabaseHas('menus', [
            'id' => $menu->id, 'name' => '新しいカット', 'price' => 7000,
            'duration_minutes' => 45, 'capacity' => 2, 'is_active' => 0,
        ]);
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'menu_id' => $menu->id,
            'start_at' => '2027-02-01 01:00:00', 'end_at' => '2027-02-01 02:30:00', 'pickup_at' => null,
        ]);
        $this->actingAs($owner)->get(route('reservations.index'))->assertOk()
            ->assertSee('新しいカット')->assertSee('2027年02月01日 10:00');
        $this->get(route('menus.index'))->assertOk()->assertDontSee('新しいカット');
        $this->actingAs($owner)->get(route('reservations.create'))->assertOk()->assertDontSee('新しいカット');
    }

    public function test_used_menu_type_cannot_be_changed_even_when_reservation_is_cancelled(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = $this->menu();
        $pet->reservations()->create([
            'menu_id' => $menu->id, 'start_at' => '2027-02-01 01:00:00',
            'end_at' => '2027-02-01 02:30:00', 'status' => 'cancelled',
        ]);

        $this->actingAs($this->admin())->from(route('admin.menus.edit', $menu))
            ->patch(route('admin.menus.update', $menu), [
                'name' => 'カット', 'type' => Menu::TYPE_SHAMPOO, 'description' => '',
                'price' => 6000, 'duration_minutes' => 45, 'capacity' => 1, 'is_active' => 1,
            ])->assertRedirect(route('admin.menus.edit', $menu))
            ->assertSessionHasErrors(['type' => '予約で使用済みのメニューは種類を変更できません。']);

        $this->get(route('admin.menus.edit', $menu))->assertOk()
            ->assertSee('id="menu-type" name="type" required disabled', false)
            ->assertSee('type="hidden" name="type" value="trimming"', false)
            ->assertSee('value="trimming" selected', false)
            ->assertDontSee('value="shampoo" selected', false);
        $this->assertDatabaseHas('menus', ['id' => $menu->id, 'type' => Menu::TYPE_TRIMMING]);
    }

    public function test_unused_menu_can_be_deleted_after_confirmation_and_csrf_form_is_present(): void
    {
        $menu = $this->menu();
        $this->actingAs($this->admin())->get(route('admin.menus.index'))->assertOk()
            ->assertSee('data-bs-target="#delete-menu-'.$menu->id.'"', false)
            ->assertSee('対象：<strong>カット</strong>', false)
            ->assertSee('予約履歴が追加されていた場合は削除せず', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('data-bs-dismiss="modal">キャンセル</button>', false)
            ->assertSee('name="_token"', false);

        $this->delete(route('admin.menus.destroy', $menu))->assertRedirect(route('admin.menus.index'))
            ->assertSessionHas('success', 'メニュー「カット」を削除しました。');
        $this->assertDatabaseMissing('menus', ['id' => $menu->id]);
    }

    public function test_used_menu_cannot_be_deleted_and_can_be_ended_then_reactivated(): void
    {
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = $this->menu();
        $reservation = $pet->reservations()->create([
            'menu_id' => $menu->id, 'start_at' => '2027-02-01 01:00:00',
            'end_at' => '2027-02-01 02:30:00', 'status' => 'cancelled',
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.menus.index'))->assertOk()
            ->assertSee('掲載を終了する')->assertSee('予約履歴あり')
            ->assertSee('対象：<strong>カット</strong>', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('data-bs-dismiss="modal">キャンセル</button>', false)
            ->assertDontSee('data-bs-target="#delete-menu-'.$menu->id.'"', false);
        $this->from(route('admin.menus.index'))->delete(route('admin.menus.destroy', $menu))
            ->assertRedirect(route('admin.menus.index'))
            ->assertSessionHasErrors(['menu' => '予約履歴があるため削除できません。掲載を終了してください。']);

        $this->patch(route('admin.menus.end', $menu))->assertRedirect(route('admin.menus.index'))
            ->assertSessionHas('success', '「カット」の掲載を終了しました。新規予約の選択肢には表示されません。');
        $this->assertDatabaseHas('menus', ['id' => $menu->id, 'is_active' => 0]);
        $this->get(route('admin.menus.index'))->assertOk()->assertSee('掲載停止')
            ->assertDontSee('data-bs-target="#end-menu-'.$menu->id.'"', false);
        $this->get(route('menus.index'))->assertOk()->assertDontSee('カット');
        $this->actingAs($owner)->get(route('reservations.create'))->assertOk()->assertDontSee('>カット（', false);
        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id, 'menu_id' => $menu->id,
            'start_at' => '2027-02-01 01:00:00', 'end_at' => '2027-02-01 02:30:00',
        ]);

        $this->actingAs($admin)->patch(route('admin.menus.update', $menu), [
            'name' => '再開カット', 'type' => Menu::TYPE_TRIMMING, 'description' => '',
            'price' => 6100, 'duration_minutes' => 60, 'capacity' => 1, 'is_active' => '1',
        ])->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseHas('menus', ['id' => $menu->id, 'name' => '再開カット', 'is_active' => 1]);
        $this->get(route('admin.menus.index'))->assertOk()->assertSee('掲載中')
            ->assertSee('data-bs-target="#end-menu-'.$menu->id.'"', false);
        $this->get(route('menus.index'))->assertOk()->assertSeeInOrder(['再開カット', '6,100円', '所要時間 60分']);
        $this->actingAs($owner)->get(route('reservations.create'))->assertOk()->assertSee('>再開カット（6,100円・60分）</option>', false);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function menu(): Menu
    {
        return Menu::create([
            'name' => 'カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6000,
            'duration_minutes' => 90, 'capacity' => 1,
        ]);
    }
}
