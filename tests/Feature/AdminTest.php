<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    // テスト専用のSQLiteを使用する
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_cannot_see_admin_link(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/')->assertDontSee('管理画面');
    }

    public function test_customer_cannot_access_admin_or_see_link(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->get('/')->assertDontSee('管理画面');
    }

    public function test_admin_can_access_admin_and_see_link(): void
    {
        $user = User::factory()->create(['name' => '<管理者>']);
        $user->role = 'admin';
        $user->save();
        $this->actingAs($user)->get('/admin')->assertOk()->assertSee('管理トップ')->assertSee('&lt;管理者&gt;', false)->assertSee('トップページへ戻る');
        $this->get('/')->assertSee('管理画面')->assertSee(route('admin.index'));
    }

    public function test_role_comparison_is_strict(): void
    {
        $user = User::factory()->create();
        $user->role = 'ADMIN';
        $user->save();
        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->get('/')->assertDontSee('管理画面');
    }
}
