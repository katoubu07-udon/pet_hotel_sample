@extends('layouts.app')

@section('content')
    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @auth
        <p class="mb-4">{{ auth()->user()->name }} さん、こんにちは。</p>
    @endauth

    <section class="home-hero" aria-labelledby="home-title">
        <div class="home-hero-copy">
            <p class="home-eyebrow">FOR YOU &amp; YOUR DOG</p>
            <h1 id="home-title">いつもの説明、<br>もう繰り返さなくて大丈夫。</h1>
            <p class="home-hero-description">食事やアレルギーなど、大切なペットの情報を、ペットごとに登録しておけます。</p>
            @guest
                <a href="{{ route('register') }}" class="btn btn-primary home-primary-button">会員登録 <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            @else
                <a href="{{ route('pets.index') }}" class="btn btn-primary home-primary-button">自分のペット <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            @endguest
        </div>
        <div class="home-hero-visual">
            <img src="{{ asset('images/facility/hero-grooming.webp') }}"
                alt="スタッフが白い犬をブラッシングしている様子"
                class="home-hero-image" fetchpriority="high">
        </div>
    </section>

    <section class="home-facilities" aria-labelledby="facilities-title">
        <p class="home-eyebrow">OUR SPACE</p>
        <h2 id="facilities-title">施設のご案内</h2>
        <p class="home-facilities-intro">わんこが過ごす空間のイメージをご紹介します。</p>
        <div class="facility-grid">
            <article class="card surface-card facility-card">
                <div class="facility-visual">
                    <img src="{{ asset('images/facility/hotel-room.webp') }}" alt="窓辺にベッドを備えた個室のお部屋"
                        loading="lazy" decoding="async">
                </div>
                <div class="card-body">
                    <h3 class="h5">個室のお部屋</h3>
                    <p class="card-text">それぞれの時間をゆったり過ごすお部屋。</p>
                </div>
            </article>
            <article class="card surface-card facility-card">
                <div class="facility-visual">
                    <img src="{{ asset('images/facility/playroom.webp') }}" alt="犬が過ごせる広々とした室内プレイルーム"
                        loading="lazy" decoding="async">
                </div>
                <div class="card-body">
                    <h3 class="h5">室内プレイルーム</h3>
                    <p class="card-text">わんこがのびのび遊ぶ室内スペース。</p>
                </div>
            </article>
            <article class="card surface-card facility-card">
                <div class="facility-visual">
                    <img src="{{ asset('images/facility/grooming-room.webp') }}" alt="トリミングテーブルと設備を備えたトリミングルーム"
                        loading="lazy" decoding="async">
                </div>
                <div class="card-body">
                    <h3 class="h5">トリミングルーム</h3>
                    <p class="card-text">わんこのお手入れをするためのお部屋。</p>
                </div>
            </article>
        </div>
        <p class="small text-body-secondary mt-3 mb-0">掲載画像はAI生成による架空施設のイメージです</p>
    </section>

    <section class="home-check" aria-labelledby="check-title">
        <h2 id="check-title" class="h5">動作確認</h2>
        <button id="check-button" type="button" class="btn btn-primary">確認する</button>
        <p id="check-message" class="mt-3" role="status"></p>
    </section>
@endsection
