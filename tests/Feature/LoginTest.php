<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginTest extends TestCase
{
    // テスト専用のSQLiteを使用する
    use RefreshDatabase;

    private function credentials(): array
    {
        return ['email' => 'member@example.com', 'password' => 'test-password'];
    }

    private function limiterKey(string $email, string $ip = '127.0.0.1'): string
    {
        return 'login:'.hash('sha256', Str::lower($email).'|'.$ip);
    }

    public function test_login_succeeds_and_clears_failures(): void
    {
        $user = User::factory()->create($this->credentials());
        $key = $this->limiterKey($user->email);
        RateLimiter::hit($key, 60);
        $this->get('/login')->assertOk()->assertSee('ログイン');
        $this->post('/login', $this->credentials())->assertRedirect(route('home'))->assertSessionHas('success', 'ログインしました。');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(0, RateLimiter::attempts($key));
        $this->get('/')->assertSee($user->name)->assertSee('ログインしました。');
        $this->get('/login')->assertRedirect('/');
        $this->get('/register')->assertRedirect('/');
    }

    public function test_invalid_credentials_have_the_same_message_and_only_email_is_retained(): void
    {
        User::factory()->create($this->credentials());
        $message = 'メールアドレスまたはパスワードが正しくありません。';
        $response = $this->from('/login')->post('/login', ['email' => 'member@example.com', 'password' => 'incorrect']);
        $response->assertRedirect('/login')->assertSessionHasErrors(['email' => $message])->assertSessionHasInput('email', 'member@example.com');
        $this->assertNull(session()->getOldInput('password'));
        $this->assertGuest();
        $this->from('/login')->post('/login', ['email' => 'missing@example.com', 'password' => 'incorrect'])->assertSessionHasErrors(['email' => $message]);
    }

    public function test_five_failures_limit_only_the_same_email_and_ip_for_one_minute(): void
    {
        User::factory()->create($this->credentials());
        $wrong = ['email' => 'member@example.com', 'password' => 'incorrect'];
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', $wrong)->assertSessionHasErrors(['email' => 'メールアドレスまたはパスワードが正しくありません。']);
        }
        $this->from('/login')->post('/login', $this->credentials())->assertSessionHasErrors('email');
        $this->assertStringContainsString('ログインの試行回数が多すぎます。', session('errors')->first('email'));
        $this->assertGuest();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])->post('/login', $this->credentials())->assertRedirect(route('home'));
        $this->assertAuthenticated();
        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->travel(61)->seconds();
        $this->post('/login', $this->credentials())->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_logout_invalidates_session_and_rotates_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['example' => 'value', '_token' => 'old-token']);
        $this->post('/logout')->assertRedirect(route('home'))->assertSessionHas('success', 'ログアウトしました。')->assertSessionMissing('example');
        $this->assertGuest();
        $this->assertNotSame('old-token', session()->token());
        $this->get('/logout')->assertMethodNotAllowed();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
    }
}
