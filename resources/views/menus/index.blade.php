@extends('layouts.app', ['pageTitle' => 'メニュー・料金'])

@section('content')
    <h1 class="h2 mb-4">メニュー・料金</h1>

    @forelse ($categories as $category => $menus)
        <section class="mb-4">
            <h2 class="h4 mb-3">{{ $category }}</h2>
            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
                @foreach ($menus as $menu)
                    <div class="col">
                        <article class="card surface-card h-100">
                            <div class="card-body">
                                <h3 class="h5">{{ $menu->name }}</h3>
                                <p class="fw-bold fs-5 mb-2">{{ $menu->priceLabel() }}</p>
                                @if (filled($menu->description))
                                    <p class="card-text" style="white-space: pre-line;">{{ $menu->description }}</p>
                                @endif
                                @if (($duration = $menu->durationLabel()) !== null)
                                    <p class="card-text">所要時間 {{ $duration }}</p>
                                @endif
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <p>掲載中のメニューはありません</p>
    @endforelse
@endsection
