<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();
        // メールアドレスとIPアドレスの組み合わせで失敗を数える
        $key = 'login:'.hash('sha256', Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'ログインの試行回数が多すぎます。'.RateLimiter::availableIn($key).'秒後にお試しください。',
            ])->status(429);
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'メールアドレスまたはパスワードが正しくありません。',
            ]);
        }

        // 成功したら失敗回数を消し、セッションIDを更新する
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'ログインしました。');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        // セッションとCSRFトークンを更新する
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'ログアウトしました。');
    }
}
