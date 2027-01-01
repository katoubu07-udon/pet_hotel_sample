@extends('layouts.app', ['pageTitle' => session('reservation_completed') ? '予約完了' : '予約入力'])

@section('content')
    <h1 class="h2 mb-4">予約入力</h1>
    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
        <p><a href="{{ route('reservations.index') }}" class="btn btn-outline-primary">自分の予約</a></p>
    @endif
    <p class="alert alert-info">内容を確認してから予約を確定できます。</p>
    @php
        $trimmingHours = \App\Support\ReservationHours::period('trimming');
        $hotelHours = \App\Support\ReservationHours::period('hotel');
    @endphp
    <section class="mb-3" aria-labelledby="reservation-hours-heading">
        <h2 id="reservation-hours-heading" class="h5">受付時間（日本時間・定休日なし）</h2>
        <ul class="mb-0">
            <li>トリミング・シャンプー：{{ \App\Support\ReservationHours::label($trimmingHours['open']) }}以降に開始し、同日の{{ \App\Support\ReservationHours::label($trimmingHours['close']) }}までに終了する時間</li>
            <li>ホテル：お預け入れ・お迎えともに{{ \App\Support\ReservationHours::label($hotelHours['open']) }}〜{{ \App\Support\ReservationHours::label($hotelHours['close']) }}。宿泊は夜間も含みます。</li>
        </ul>
    </section>

    <form method="POST" action="{{ route('reservations.confirm') }}" enctype="multipart/form-data" class="card surface-card">
        @csrf
        <input type="hidden" name="reservation_draft" value="{{ $draft }}">
        <div class="card-body">
            <div class="mb-3">
                <label for="pet_id" class="form-label">ペット</label>
                <select id="pet_id" name="pet_id" required class="form-select @error('pet_id') is-invalid @enderror" @if ($pets->isEmpty()) disabled aria-describedby="pet-help" @elseif ($errors->has('pet_id')) aria-describedby="pet-error" @endif @error('pet_id') aria-invalid="true" @enderror>
                    <option value="">ペットを選択してください</option>
                    @foreach ($pets as $pet)
                        <option value="{{ $pet->id }}" @selected(in_array($input['pet_id'] ?? null, [$pet->id, (string) $pet->id], true))>{{ $pet->name }}</option>
                    @endforeach
                </select>
                @error('pet_id') <p id="pet-error" class="invalid-feedback">{{ $message }}</p> @enderror
                @if ($pets->isEmpty())
                    <p id="pet-help" class="form-text mb-0">登録済みのペットがいません。<a href="{{ route('pets.create') }}">ペットを登録する</a></p>
                @endif
            </div>

            <div class="mb-3">
                <label for="menu_id" class="form-label">メニュー</label>
                <select id="menu_id" name="menu_id" required class="form-select @error('menu_id') is-invalid @enderror" @if ($menus->isEmpty()) disabled aria-describedby="menu-help" @elseif ($errors->has('menu_id')) aria-describedby="menu-error" @endif @error('menu_id') aria-invalid="true" @enderror>
                    <option value="" data-start-first="{{ $unselectedBounds['first'] }}" data-start-last="{{ $unselectedBounds['last'] }}">メニューを選択してください</option>
                    @foreach ($menus as $menu)
                        @php
                            $isHotel = $menu->type === \App\Models\Menu::TYPE_HOTEL;
                            $duration = $menu->durationLabel();
                            $details = $menu->priceLabel().($duration === null ? '' : '・'.$duration);
                            $bounds = $menuStartBounds[$menu->id];
                        @endphp
                        <option @if ($isHotel) data-requires-pickup @endif @if ($bounds !== null) data-start-first="{{ $bounds['first'] }}" data-start-last="{{ $bounds['last'] }}" @endif value="{{ $menu->id }}" @selected(in_array($input['menu_id'] ?? null, [$menu->id, (string) $menu->id], true))>{{ $menu->name }}（{{ $details }}）</option>
                    @endforeach
                </select>
                @error('menu_id') <p id="menu-error" class="invalid-feedback">{{ $message }}</p> @enderror
                <p id="menu-no-start-times" class="form-text mb-0" @if ($startBounds !== null) hidden @endif>営業時間内に開始できる時刻がありません。別のメニューを選んでください。</p>
                @if ($menus->isEmpty())
                    <p id="menu-help" class="form-text mb-0">現在選べるメニューはありません。</p>
                @endif
            </div>

            @include('reservations.datetime-fields', [
                'field' => 'start_at', 'label' => '希望開始日時', 'help' => '予約日時は現在より後の日時を選んでください。',
                'minimumDate' => $minimumStartDate, 'enabled' => true, 'bounds' => $startBounds,
            ])
            @include('reservations.datetime-fields', [
                'field' => 'pickup_at', 'label' => 'お迎え予定日時', 'help' => '預け入れ日の翌日以降を指定してください。',
                'minimumDate' => null, 'enabled' => $showPickup, 'bounds' => $pickupBounds,
            ])
            <div class="mb-3">
                <label for="reservation-note" class="form-label">ご希望・備考（任意）</label>
                @php($oldNote = $input['note'] ?? null)
                <textarea id="reservation-note" name="note" rows="4" maxlength="{{ \App\Http\Requests\ConfirmReservationRequest::NOTE_MAX_LENGTH }}"
                    class="form-control @error('note') is-invalid @enderror"
                    aria-describedby="reservation-note-help @error('note') reservation-note-error @enderror"
                    @error('note') aria-invalid="true" @enderror>{{ "\n".(is_string($oldNote) ? $oldNote : '') }}</textarea>
                <p id="reservation-note-help" class="form-text mb-0">例：耳は長めに、食事についてのお願いなど</p>
                @error('note') <p id="reservation-note-error" class="invalid-feedback mb-0">{{ $message }}</p> @enderror
            </div>
            <fieldset id="cut-image-fields" class="mb-3" @if ($showPickup) hidden disabled @endif>
                <label for="cut-image" class="form-label">カットイメージの参考画像（任意）</label>
                <input type="file" id="cut-image" name="cut_image" accept="image/jpeg,image/png,image/webp"
                    class="form-control @if ($errors->hasAny(['cut_image', 'cut_image_token'])) is-invalid @endif"
                    aria-describedby="cut-image-help @if ($errors->hasAny(['cut_image', 'cut_image_token'])) cut-image-errors @endif"
                    @if ($errors->hasAny(['cut_image', 'cut_image_token'])) aria-invalid="true" @endif>
                <p id="cut-image-help" class="form-text">トリミング予約のみ。JPEG・PNG・WebPのいずれか1枚、2MBまで、縦横各4096ピクセル以内。</p>
                @if ($cutImageToken !== null)
                    <input type="hidden" name="cut_image_token" value="{{ $cutImageToken }}">
                    <img class="img-fluid reservation-cut-image rounded mb-2" src="{{ route('reservations.drafts.image', ['draft' => $draft, 'token' => $cutImageToken]) }}" alt="添付中の参考画像">
                    <p class="form-text">別の画像を選ぶと差し替わります。</p>
                    <div class="form-check">
                        <input type="checkbox" id="remove-cut-image" name="remove_cut_image" value="1" class="form-check-input">
                        <label for="remove-cut-image" class="form-check-label">新しい画像を選ばず、現在の添付を外す</label>
                    </div>
                @elseif (isset($input['cut_image_token']))
                    <p class="form-text">添付画像を利用できません。必要な場合は画像を選び直してください。</p>
                @endif
            </fieldset>
            @if ($errors->hasAny(['cut_image', 'cut_image_token', 'reservation_draft', 'remove_cut_image']))
                <div id="cut-image-errors" class="alert alert-danger" role="alert">
                    @foreach ($errors->get('cut_image') as $error)
                        <p class="mb-0">{{ $error }}</p>
                    @endforeach
                    @foreach (['cut_image_token', 'reservation_draft', 'remove_cut_image'] as $field)
                        @error($field) <p class="mb-0">{{ $message }}</p> @enderror
                    @endforeach
                </div>
            @endif
            <button type="submit" class="btn btn-reservation" @disabled($pets->isEmpty() || $menus->isEmpty())>内容を確認する</button>
        </div>
    </form>
@endsection
