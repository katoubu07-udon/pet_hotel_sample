@extends('layouts.app', ['pageTitle' => '管理トップ'])

@section('content')
    <h1 class="h2 mb-4">管理トップ</h1>
    <div class="card shadow-sm">
        <div class="card-body">
            {{-- 会員名はBladeが自動でエスケープする --}}
            <p>{{ auth()->user()->name }} さん、こんにちは。</p>
            <a href="{{ route('admin.reservations.index') }}" class="btn btn-primary">予約一覧</a>
            <a href="{{ route('admin.menus.index') }}" class="btn btn-outline-primary">メニュー管理</a>
            <a href="{{ route('home') }}" class="btn btn-outline-primary">トップページへ戻る</a>
        </div>
    </div>
@endsection
