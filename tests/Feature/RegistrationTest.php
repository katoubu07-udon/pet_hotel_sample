<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    // テスト専用のSQLiteで各テストを実行する
    use RefreshDatabase;

    private function registrationData(): array
    {
        return [
            'name' => '山田 花子',
            'email' => 'hanako@example.com',
            'phone' => '090-1234-5678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }

    public function test_customer_can_register_and_is_logged_in(): void
    {
        $this->get('/register')->assertOk()->assertSee('会員登録');
        $response = $this->post('/register', $this->registrationData());
        $user = User::where('email', 'hanako@example.com')->firstOrFail();

        $response->assertRedirect(route('home'))->assertSessionHas('success');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('customer', $user->role);
        $this->assertSame('090-1234-5678', $user->phone);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->get('/')->assertSee('会員登録が完了しました。')->assertSee('山田 花子');
        $this->get('/register')->assertRedirect('/');
    }

    public function test_invalid_input_is_rejected_and_safe_input_is_retained(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => str_repeat('a', 101), 'email' => 'invalid', 'phone' => str_repeat('1', 31),
            'password' => 'short', 'password_confirmation' => 'different',
        ]);
        $response->assertRedirect('/register')->assertSessionHasErrors(['name', 'email', 'phone', 'password']);
        $response->assertSessionHasInput('email', 'invalid')->assertSessionHasInput('phone', str_repeat('1', 31));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertDatabaseCount('users', 0);
        $this->from('/register')->post('/register', [])->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'hanako@example.com']);
        $this->post('/register', $this->registrationData())->assertSessionHasErrors(['email']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_submitted_admin_role_is_ignored(): void
    {
        $this->post('/register', array_merge($this->registrationData(), ['role' => 'admin']))->assertRedirect(route('home'));
        $this->assertDatabaseHas('users', ['email' => 'hanako@example.com', 'role' => 'customer']);
    }
}
