@extends('layouts.app', ['pageTitle' => '会員登録'])

@section('content')
    <h1 class="h2 mb-4">会員登録</h1>
    <form method="POST" action="{{ route('register.store') }}" class="card card-body shadow-sm">
        {{-- 不正な送信を防ぐためのトークン --}}
        @csrf
        <div class="mb-3">
            <label for="name" class="form-label">氏名（必須）</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="100" required autocomplete="name" class="form-control @error('name') is-invalid @enderror" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
            @error('name') <div id="name-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">メールアドレス（必須）</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email" class="form-control @error('email') is-invalid @enderror" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email') <div id="email-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="phone" class="form-label">電話番号（任意）</label>
            <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" maxlength="30" autocomplete="tel" class="form-control @error('phone') is-invalid @enderror" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
            @error('phone') <div id="phone-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">パスワード（必須・8文字以上）</label>
            <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" class="form-control @error('password') is-invalid @enderror" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password') <div id="password-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">パスワード確認（必須）</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="form-control @error('password') is-invalid @enderror" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
        </div>
        <div><button type="submit" class="btn btn-primary">登録する</button></div>
    </form>
@endsection
