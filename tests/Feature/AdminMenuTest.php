<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use App\Services\ReserveSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_management_requires_the_existing_admin_gate(): void
    {
        $this->get(route('admin.menus.index'))->assertRedirect(route('login'));
        $owner = User::factory()->create();
        $this->actingAs($owner)->get(route('admin.index'))->assertForbidden();
        $this->get(route('admin.menus.index'))->assertForbidden();
        $this->get(route('admin.menus.create'))->assertForbidden();
        $this->post(route('admin.menus.store'), [])->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.index'))->assertOk()
            ->assertSee('href="'.route('admin.menus.index').'"', false);
        $this->get(route('admin.menus.index'))->assertOk()
            ->assertSee('メニュー管理')->assertSee('メニューを新規登録');
        $this->get(route('admin.menus.create'))->assertOk()
            ->assertSee('name="_token"', false)
            ->assertSee('全メニューで共有します');
    }

    public function test_admin_can_create_public_menu_with_only_validated_values(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create();
        $description = '<長文の説明> '.str_repeat('説明', 40).'全文の末尾';
        $payload = [
            'name' => '<トリミング>', 'type' => Menu::TYPE_TRIMMING, 'description' => $description,
            'price' => '0', 'duration_minutes' => '75', 'capacity' => '3', 'is_active' => '1',
            'user_id' => $other->id, 'reserved_count' => '999',
        ];

        $this->actingAs($admin)->post(route('admin.menus.store'), $payload)
            ->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseHas('menus', [
            'name' => '<トリミング>', 'type' => Menu::TYPE_TRIMMING, 'description' => $description,
            'price' => 0, 'duration_minutes' => 75, 'capacity' => 3, 'is_active' => 1,
        ]);
        $menu = Menu::query()->sole();
        $this->get(route('admin.menus.index'))->assertOk()->assertSeeText('メニューを登録しました。')
            ->assertSeeText('<トリミング>')->assertSee('&lt;トリミング&gt;', false)
            ->assertSee('&lt;長文の説明&gt;', false)->assertDontSee('全文の末尾')
            ->assertSee('…</p>', false)
            ->assertSee('href="'.route('admin.menus.edit', $menu).'"', false)
            ->assertSee('bg-success-subtle text-success-emphasis">掲載中</span>', false)
            ->assertSeeText('トリミング')->assertSeeText('0円')->assertSeeText('75分')->assertSeeText('3頭');
        $this->get(route('admin.menus.edit', $menu))->assertOk()->assertSee($description);
        $this->get(route('menus.index'))->assertOk()
            ->assertSee('&lt;トリミング&gt;', false)->assertSee('0円', false)
            ->assertDontSee('<trimming>', false);
        $this->actingAs($other)->get(route('reservations.create'))->assertOk()
            ->assertSee('value="1" >&lt;トリミング&gt;（0円・75分）</option>', false)
            ->assertDontSee('><トリミング>（', false);
    }

    public function test_hotel_uses_shared_room_capacity_and_does_not_accept_individual_values(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menus.store'), [
            'name' => '新しいホテルプラン', 'type' => Menu::TYPE_HOTEL, 'description' => '個室',
            'price' => 5000, 'is_active' => '1', 'capacity' => '999', 'duration_minutes' => '10',
        ])->assertRedirect(route('admin.menus.index'));

        $hotel = Menu::query()->sole();
        $this->assertSame(1, $hotel->capacity);
        $this->assertNull($hotel->duration_minutes);
        $this->get(route('admin.menus.index'))->assertOk()->assertSeeText('総室数')
            ->assertSeeText(ReserveSlot::HOTEL_CAPACITY.'室')->assertSeeText('全ホテル共通')
            ->assertSeeText('5,000円／泊');
        $this->get(route('menus.index'))->assertOk()->assertSeeText('新しいホテルプラン');
        $this->actingAs(User::factory()->create())->get(route('reservations.create'))->assertOk()
            ->assertSee('data-requires-pickup', false)->assertSeeText('新しいホテルプラン');
    }

    public function test_inactive_menu_is_saved_but_hidden_from_member_pages_and_reservation_options(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menus.store'), [
            'name' => '停止中コース', 'type' => Menu::TYPE_SHAMPOO, 'description' => '', 'price' => 2300,
            'duration_minutes' => 40, 'capacity' => 2, 'is_active' => '0',
        ])->assertRedirect(route('admin.menus.index'));
        $this->assertDatabaseHas('menus', ['name' => '停止中コース', 'is_active' => 0]);

        $this->get(route('admin.menus.index'))->assertOk()->assertSeeText('停止中コース')
            ->assertSee('bg-secondary-subtle text-secondary-emphasis">掲載停止</span>', false);
        $this->get(route('menus.index'))->assertOk()->assertDontSee('停止中コース');
        $this->actingAs(User::factory()->create())->get(route('reservations.create'))
            ->assertOk()->assertDontSee('停止中コース');
    }

    public function test_invalid_values_show_japanese_errors_restore_input_and_do_not_save(): void
    {
        $this->actingAs($this->admin())->from(route('admin.menus.create'))->post(route('admin.menus.store'), [
            'name' => str_repeat('名', 101), 'type' => Menu::TYPE_TRIMMING, 'description' => str_repeat('説明', 1001),
            'price' => '-1', 'duration_minutes' => '0', 'capacity' => '1.5', 'is_active' => 'no',
        ])->assertRedirect(route('admin.menus.create'))
            ->assertSessionHasErrors([
                'name' => 'メニュー名は100文字以内で入力してください。',
                'description' => '説明は2000文字以内で入力してください。',
                'price' => '料金は0以上で入力してください。',
                'duration_minutes' => '所要時間は1分以上で入力してください。',
                'capacity' => '定員は1以上の整数で入力してください。',
                'is_active' => '掲載状態を選択してください。',
            ]);
        $this->get(route('admin.menus.create'))->assertOk()
            ->assertSee('id="menu-name" name="name" type="text" maxlength="100" required value="'.str_repeat('名', 100), false)
            ->assertSee('id="menu-price" name="price" type="number" min="0" max="4294967295" step="1" required value="-1"', false)
            ->assertSee('value="trimming" selected', false);
        $this->assertDatabaseCount('menus', 0);
    }

    public function test_name_price_and_required_fields_are_validated(): void
    {
        $this->actingAs($this->admin());
        foreach ([
            ['data' => ['name' => 'A', 'type' => 'other', 'price' => '1', 'duration_minutes' => '1', 'capacity' => '1', 'is_active' => '1'], 'error' => 'type'],
            ['data' => ['name' => '', 'type' => 'trimming', 'price' => '0', 'duration_minutes' => '1', 'capacity' => '1', 'is_active' => '1'], 'error' => 'name'],
            ['data' => ['name' => 'A', 'type' => 'trimming', 'price' => '1.5', 'duration_minutes' => '1', 'capacity' => '1', 'is_active' => '1'], 'error' => 'price'],
            ['data' => ['name' => 'A', 'type' => 'trimming', 'price' => '1', 'duration_minutes' => '', 'capacity' => '1', 'is_active' => '1'], 'error' => 'duration_minutes'],
            ['data' => ['name' => 'A', 'type' => 'trimming', 'price' => '1', 'duration_minutes' => '1', 'capacity' => '', 'is_active' => '1'], 'error' => 'capacity'],
        ] as $case) {
            $this->post(route('admin.menus.store'), $case['data'])->assertSessionHasErrors($case['error']);
        }
        $this->assertDatabaseCount('menus', 0);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }
}
