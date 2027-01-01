@extends('layouts.app', ['pageTitle' => '自分の予約'])

@section('content')
    <h1 class="h2 mb-4">自分の予約</h1>

    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
    @endif
    @error('cancellation')
        <p class="alert alert-danger" role="alert">{{ $message }}</p>
    @enderror

    @if ($reservations->total() === 0)
        <p>予約はまだありません。</p>
        <a href="{{ route('reservations.create') }}" class="btn btn-reservation">予約する</a>
    @else
        <p class="text-body-secondary">日時は日本時間で表示しています。</p>
        <div class="row row-cols-1 row-cols-md-2 g-3 mb-4">
            @foreach ($reservations as $reservation)
                <div class="col">
                    <article class="card surface-card h-100">
                        <div class="card-body">
                            <h2 class="h5">{{ $reservation->pet->name }}</h2>
                            <p class="mb-3">{{ $reservation->menu->name }}</p>
                            <dl class="row mb-0">
                                <dt class="col-sm-5">開始日時</dt>
                                <dd class="col-sm-7">{{ $reservation->start_at->timezone($timezone)->format('Y年m月d日 H:i') }}</dd>
                                <dt class="col-sm-5">終了日時</dt>
                                <dd class="col-sm-7">{{ $reservation->end_at->timezone($timezone)->format('Y年m月d日 H:i') }}</dd>
                                @if ($reservation->pickup_at !== null)
                                    <dt class="col-sm-5">お迎え予定日時</dt>
                                    <dd class="col-sm-7">{{ $reservation->pickup_at->timezone($timezone)->format('Y年m月d日 H:i') }}</dd>
                                @endif
                                <dt class="col-sm-5">ステータス</dt>
                                <dd class="col-sm-7">
                                    <span @class(['badge text-wrap text-start', 'text-bg-secondary' => $reservation->status === \App\Models\Reservation::STATUS_CANCELLED, 'text-bg-light' => $reservation->status !== \App\Models\Reservation::STATUS_CANCELLED])>
                                        {{ \App\Models\Reservation::STATUS_LABELS[$reservation->status] ?? '不明' }}
                                    </span>
                                </dd>
                                <dt class="col-sm-5">ご希望・備考</dt>
                                <dd class="col-sm-7 reservation-note mb-0">{{ filled($reservation->note) ? $reservation->note : '備考なし' }}</dd>
                            </dl>
                            @if ($reservation->cut_image_path !== null)
                                <a href="{{ route('reservations.cut-image', $reservation) }}" class="d-block mt-3">カットイメージの参考画像を表示</a>
                            @endif
                            @if ($reservation->canBeCancelledByOwner($now))
                                <button type="button" class="btn btn-outline-danger mt-3" data-bs-toggle="modal" data-bs-target="#cancel-reservation-{{ $reservation->id }}">予約をキャンセル</button>
                            @endif
                        </div>
                    </article>
                    @if ($reservation->canBeCancelledByOwner($now))
                        <div class="modal fade" id="cancel-reservation-{{ $reservation->id }}" tabindex="-1" aria-labelledby="cancel-title-{{ $reservation->id }}" aria-describedby="cancel-details-{{ $reservation->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form method="POST" action="{{ route('reservations.cancel', $reservation) }}" class="modal-content">
                                    @csrf
                                    @method('PATCH')
                                    <div class="modal-header">
                                        <h2 class="modal-title h5" id="cancel-title-{{ $reservation->id }}">この予約をキャンセルしますか？</h2>
                                    </div>
                                    <div class="modal-body" id="cancel-details-{{ $reservation->id }}">
                                        <dl class="mb-0 text-break">
                                            <dt>ペット</dt>
                                            <dd>{{ $reservation->pet->name }}</dd>
                                            <dt>メニュー</dt>
                                            <dd>{{ $reservation->menu->name }}</dd>
                                            <dt>予約日時（日本時間）</dt>
                                            <dd class="mb-0">{{ $reservation->start_at->timezone($timezone)->format('Y年m月d日 H:i') }} ～ {{ $reservation->end_at->timezone($timezone)->format('Y年m月d日 H:i') }}</dd>
                                        </dl>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">閉じる</button>
                                        <button type="submit" class="btn btn-danger">キャンセルを確定する</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        {{ $reservations->links() }}
    @endif
@endsection
