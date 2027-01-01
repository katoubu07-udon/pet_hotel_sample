@extends('layouts.app', ['pageTitle' => 'ログイン'])

@section('content')
    <h1 class="h2 mb-4">ログイン</h1>
    <form method="POST" action="{{ route('login.store') }}" class="card card-body shadow-sm">
        {{-- 不正な送信を防ぐためのトークン --}}
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">メールアドレス</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email" class="form-control @error('email') is-invalid @enderror" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email') <div id="email-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">パスワード</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="form-control @error('password') is-invalid @enderror" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password') <div id="password-error" class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
        </div>
        <div><button type="submit" class="btn btn-primary">ログイン</button></div>
    </form>
@endsection
