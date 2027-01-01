<header class="site-header">
    <nav class="navbar navbar-expand-lg site-nav" aria-label="メインナビゲーション">
        <div class="container">
            <a class="navbar-brand site-brand d-flex align-items-center gap-2" href="{{ route('home') }}">
                <i class="bi bi-house-heart-fill site-brand-icon" aria-hidden="true"></i>
                <span>わんこのおうち <span class="site-brand-subtitle">PAW STAY</span></span>
            </a>
            <button class="navbar-toggler d-none d-md-inline-block d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#site-navigation" aria-controls="site-navigation" aria-expanded="false" aria-label="メニューを開閉">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="site-navigation">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}" href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>ホーム</a></li>
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('menus.index') ? 'active' : '' }}" href="{{ route('menus.index') }}" @if (request()->routeIs('menus.index')) aria-current="page" @endif>メニュー・料金</a></li>
                    @guest
                        <li class="nav-item"><a class="nav-link {{ request()->routeIs('register') ? 'active' : '' }}" href="{{ route('register') }}" @if (request()->routeIs('register')) aria-current="page" @endif>会員登録</a></li>
                        <li class="nav-item"><a class="nav-link {{ request()->routeIs('login') ? 'active' : '' }}" href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @endif>ログイン</a></li>
                    @else
                        <li class="nav-item"><a class="nav-link {{ request()->routeIs('pets.*') ? 'active' : '' }}" href="{{ route('pets.index') }}" @if (request()->routeIs('pets.index')) aria-current="page" @endif>自分のペット</a></li>
                        <li class="nav-item"><a class="nav-link {{ request()->routeIs('reservations.index') ? 'active' : '' }}" href="{{ route('reservations.index') }}" @if (request()->routeIs('reservations.index')) aria-current="page" @endif>自分の予約</a></li>
                        @can('access-admin')
                            <li class="nav-item"><a class="nav-link {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.index') }}" @if (request()->routeIs('admin.index')) aria-current="page" @endif>管理画面</a></li>
                        @endcan
                        <li class="nav-item my-2 my-lg-0">
                            <a class="btn btn-reservation" href="{{ route('reservations.create') }}" @if (request()->routeIs('reservations.create')) aria-current="page" @endif>予約する</a>
                        </li>
                        <li class="nav-item">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary my-2 my-lg-0">ログアウト</button>
                            </form>
                        </li>
                    @endguest
                </ul>
            </div>
        </div>
    </nav>
</header>
