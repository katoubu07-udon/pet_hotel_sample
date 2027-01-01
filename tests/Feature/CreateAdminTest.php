<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    // 管理者を作成するのはテスト専用のSQLiteだけ
    use RefreshDatabase;

    public function test_command_creates_admin_with_a_hashed_password(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('氏名', '管理 太郎')
            ->expectsQuestion('メールアドレス', 'admin@example.com')
            ->expectsQuestion('パスワード', 'test-password')
            ->expectsQuestion('パスワード確認', 'test-password')
            ->expectsOutput('管理者を作成しました。')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('test-password', $user->password));
        $this->assertNotSame('test-password', $user->password);
    }

    public function test_existing_user_is_not_changed(): void
    {
        $user = User::factory()->create(['email' => 'existing@example.com']);
        $before = $user->fresh()->getAttributes();
        $this->artisan('app:create-admin')
            ->expectsQuestion('氏名', '管理 太郎')
            ->expectsQuestion('メールアドレス', 'existing@example.com')
            ->expectsQuestion('パスワード', 'test-password')
            ->expectsQuestion('パスワード確認', 'test-password')
            ->expectsOutput('このメールアドレスは既に登録されています。')
            ->assertFailed();
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_fields_and_password_confirmation_are_rejected(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('氏名', str_repeat('a', 101))
            ->expectsQuestion('メールアドレス', 'invalid')
            ->expectsQuestion('パスワード', 'short')
            ->expectsQuestion('パスワード確認', 'different')
            ->expectsOutput('氏名は100文字以内で入力してください。')
            ->expectsOutput('有効なメールアドレスを入力してください。')
            ->expectsOutput('パスワードは8文字以上で入力してください。')
            ->expectsOutput('パスワード確認が一致しません。')
            ->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
