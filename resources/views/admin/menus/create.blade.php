@extends('layouts.app', ['pageTitle' => 'メニューを新規登録'])

@section('content')
    <h1 class="h2 mb-4">メニューを新規登録</h1>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <p class="fw-bold">入力内容を確認してください。</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.menus.store') }}" class="card surface-card">
        @csrf
        <div class="card-body">
            <div class="mb-3">
                <label for="menu-name" class="form-label">メニュー名</label>
                <input id="menu-name" name="name" type="text" maxlength="100" required value="{{ old('name') }}"
                    class="form-control @error('name') is-invalid @enderror"
                    @error('name') aria-invalid="true" aria-describedby="menu-name-error" @enderror>
                @error('name') <div id="menu-name-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label for="menu-type" class="form-label">種類</label>
                <select id="menu-type" name="type" required class="form-select @error('type') is-invalid @enderror"
                    @error('type') aria-invalid="true" aria-describedby="menu-type-error" @enderror>
                    <option value="">種類を選択</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <div id="menu-type-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label for="menu-description" class="form-label">説明</label>
                <textarea id="menu-description" name="description" maxlength="2000" rows="4"
                    class="form-control @error('description') is-invalid @enderror"
                    @error('description') aria-invalid="true" aria-describedby="menu-description-error" @enderror>{{ old('description') }}</textarea>
                @error('description') <div id="menu-description-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3">
                <label for="menu-price" class="form-label">料金（円）</label>
                <input id="menu-price" name="price" type="number" min="0" max="4294967295" step="1" required value="{{ old('price') }}"
                    class="form-control @error('price') is-invalid @enderror"
                    @error('price') aria-invalid="true" aria-describedby="menu-price-error" @enderror>
                @error('price') <div id="menu-price-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3" data-duration-field @if (old('type') === \App\Models\Menu::TYPE_HOTEL) hidden @endif>
                <label for="menu-duration" class="form-label">所要時間（分）</label>
                <input id="menu-duration" name="duration_minutes" type="number" min="1" max="4294967295" step="1" value="{{ old('duration_minutes') }}"
                    class="form-control @error('duration_minutes') is-invalid @enderror"
                    @error('duration_minutes') aria-invalid="true" aria-describedby="menu-duration-error" @enderror>
                <div class="form-text">トリミングとシャンプーで入力してください。ホテルには適用されません。</div>
                @error('duration_minutes') <div id="menu-duration-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="mb-3" data-capacity-field @if (old('type') === \App\Models\Menu::TYPE_HOTEL) hidden @endif>
                <label for="menu-capacity" class="form-label">定員（頭）</label>
                <input id="menu-capacity" name="capacity" type="number" min="1" max="4294967295" step="1" value="{{ old('capacity') }}"
                    class="form-control @error('capacity') is-invalid @enderror"
                    @error('capacity') aria-invalid="true" aria-describedby="menu-capacity-error" @enderror>
                <div class="form-text">トリミングとシャンプーで入力してください。</div>
                @error('capacity') <div id="menu-capacity-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <p class="form-text" data-hotel-capacity-note hidden>
                ホテルは総室数 {{ \App\Services\ReserveSlot::HOTEL_CAPACITY }}室を全メニューで共有します。
            </p>
            <fieldset class="mb-4">
                <legend class="form-label fs-6">掲載状態</legend>
                @foreach ([1 => '有効（会員向けに表示）', 0 => '無効（非表示）'] as $value => $label)
                    <div class="form-check">
                        <input class="form-check-input" type="radio" id="menu-active-{{ $value }}" name="is_active" value="{{ $value }}" @checked((string) old('is_active', '1') === (string) $value)>
                        <label class="form-check-label" for="menu-active-{{ $value }}">{{ $label }}</label>
                    </div>
                @endforeach
                @error('is_active') <div class="text-danger small" role="alert">{{ $message }}</div> @enderror
            </fieldset>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">登録する</button>
                <a href="{{ route('admin.menus.index') }}" class="btn btn-outline-primary">一覧へ戻る</a>
            </div>
        </div>
    </form>
@endsection
