@php
    $mobileLinks = [
        'home' => ['ホーム', 'house-door'],
        'menus.index' => ['メニュー', 'list-ul'],
        'reservations.create' => ['予約', 'calendar-plus'],
        'reservations.index' => ['自分の予約', 'calendar-check'],
    ];
    $moreIsCurrent = request()->routeIs('login', 'register', 'pets.*', 'admin.*');
@endphp

<nav id="mobile-navigation" class="mobile-nav fixed-bottom d-md-none" aria-label="スマホ用ナビゲーション">
    <ul class="mobile-nav-items list-unstyled mb-0">
        @foreach ($mobileLinks as $route => [$label, $icon])
            @php
                $isReservation = $route === 'reservations.create';
                $current = request()->routeIs($route) ? 'page' : null;
                if ($isReservation && request()->routeIs('reservations.confirm')) {
                    $current = 'location';
                }
            @endphp
            <li>
                <a href="{{ route($route) }}" @class(['mobile-nav-link', 'mobile-nav-reservation' => $isReservation])
                    @if ($current !== null) aria-current="{{ $current }}" @endif>
                    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
                    <span>{{ $label }}</span>
                </a>
            </li>
        @endforeach
        <li>
            <button type="button" class="mobile-nav-link" data-bs-toggle="offcanvas" data-bs-target="#mobile-nav-more"
                aria-controls="mobile-nav-more" aria-haspopup="dialog" @if ($moreIsCurrent) aria-current="true" @endif>
                <i class="bi bi-three-dots" aria-hidden="true"></i>
                <span>その他</span>
            </button>
        </li>
    </ul>
</nav>

<div class="offcanvas-md offcanvas-bottom d-md-none mobile-nav-more" id="mobile-nav-more" tabindex="-1" aria-labelledby="mobile-nav-more-title">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title h5" id="mobile-nav-more-title">その他</h2>
        <button type="button" class="btn btn-outline-primary mobile-nav-more-close" data-bs-dismiss="offcanvas" data-bs-target="#mobile-nav-more">閉じる</button>
    </div>
    <div class="offcanvas-body">
        <ul class="list-unstyled list-group mb-0">
            @guest
                <li class="list-group-item p-0">
                    <a class="list-group-item-action mobile-nav-more-link" href="{{ route('register') }}" @if (request()->routeIs('register')) aria-current="page" @endif>会員登録</a>
                </li>
                <li class="list-group-item p-0">
                    <a class="list-group-item-action mobile-nav-more-link" href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @endif>ログイン</a>
                </li>
            @else
                <li class="list-group-item p-0">
                    <a class="list-group-item-action mobile-nav-more-link" href="{{ route('pets.index') }}" @if (request()->routeIs('pets.*')) aria-current="{{ request()->routeIs('pets.index') ? 'page' : 'location' }}" @endif>自分のペット</a>
                </li>
                @can('access-admin')
                    <li class="list-group-item p-0">
                        <a class="list-group-item-action mobile-nav-more-link" href="{{ route('admin.index') }}" @if (request()->routeIs('admin.*')) aria-current="{{ request()->routeIs('admin.index') ? 'page' : 'location' }}" @endif>管理画面</a>
                    </li>
                @endcan
                <li class="list-group-item p-0">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="list-group-item-action mobile-nav-more-link">ログアウト</button>
                    </form>
                </li>
            @endguest
        </ul>
    </div>
</div>
