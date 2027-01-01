@extends('layouts.app', ['pageTitle' => '予約内容の確認'])

@section('content')
    <h1 class="h2 mb-4">予約内容の確認</h1>
    <p class="alert alert-info">空き状況は予約の確定時に確認します。</p>

    <div class="card surface-card mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4">ペット</dt>
                <dd class="col-sm-8">{{ $pet->name }}</dd>
                <dt class="col-sm-4">メニュー</dt>
                <dd class="col-sm-8">{{ $menu->name }}</dd>
                <dt class="col-sm-4">{{ $isHotel ? '預け入れ予定日時' : '開始予定日時' }}（日本時間）</dt>
                <dd class="col-sm-8">{{ $startAt->format('Y年m月d日 H:i') }}</dd>
                <dt class="col-sm-4">{{ $isHotel ? 'お迎え予定日時' : '終了予定日時' }}（日本時間）</dt>
                <dd class="col-sm-8">{{ $endAt->format('Y年m月d日 H:i') }}</dd>
                <dt class="col-sm-4">ご希望・備考</dt>
                <dd class="col-sm-8 reservation-note mb-0">{{ filled($note) ? $note : '備考なし' }}</dd>
                @if ($cutImageToken !== null)
                    <dt class="col-sm-4">カットイメージの参考画像</dt>
                    <dd class="col-sm-8 mb-0">
                        <img class="img-fluid reservation-cut-image rounded" src="{{ route('reservations.drafts.image', ['draft' => $draft, 'token' => $cutImageToken]) }}" alt="添付したカットイメージの参考画像">
                    </dd>
                @endif
            </dl>
        </div>
    </div>
    <form method="POST" action="{{ route('reservations.store') }}" class="d-flex flex-wrap gap-2">
        @csrf
        <input type="hidden" name="pet_id" value="{{ $pet->id }}">
        <input type="hidden" name="menu_id" value="{{ $menu->id }}">
        <input type="hidden" name="start_at" value="{{ $startAt->format('Y-m-d\TH:i') }}">
        @if ($isHotel)
            <input type="hidden" name="pickup_at" value="{{ $endAt->format('Y-m-d\TH:i') }}">
        @endif
        <input type="hidden" name="note" value="{{ $note }}">
        @if ($draft !== null)
            <input type="hidden" name="reservation_draft" value="{{ $draft }}">
        @endif
        @if ($cutImageToken !== null)
            <input type="hidden" name="cut_image_token" value="{{ $cutImageToken }}">
        @endif
        <button type="submit" class="btn btn-reservation">予約を確定する</button>
        <a href="{{ route('reservations.create', $draft === null ? [] : ['draft' => $draft]) }}" class="btn btn-outline-primary">入力画面に戻る</a>
    </form>
@endsection
