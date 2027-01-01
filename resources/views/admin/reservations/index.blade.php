@extends('layouts.app', ['pageTitle' => '管理者予約一覧'])

@section('content')
    <h1 class="h2 mb-4">予約一覧</h1>

    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
    @endif
    @foreach ($errors->all() as $error)
        <p class="alert alert-danger" role="alert">{{ $error }}</p>
    @endforeach

    <section class="card mb-4" aria-labelledby="current-pet-count-heading">
        <div class="card-body">
            <h2 id="current-pet-count-heading" class="h5">現在のお預かり</h2>
            <p class="mb-0"><strong>{{ $currentPetCount }}頭</strong>（来店済み・未完了のペット）</p>
        </div>
    </section>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.reservations.index', ['day' => 'today']) }}" @class(['btn', 'btn-primary' => $day === 'today', 'btn-outline-primary' => $day !== 'today']) @if ($day === 'today') aria-current="page" @endif>本日</a>
        <a href="{{ route('admin.reservations.index', ['day' => 'tomorrow']) }}" @class(['btn', 'btn-primary' => $day === 'tomorrow', 'btn-outline-primary' => $day !== 'tomorrow']) @if ($day === 'tomorrow') aria-current="page" @endif>明日</a>
    </div>
    <form method="GET" action="{{ route('admin.reservations.index') }}" class="mb-4">
        <input type="hidden" name="day" value="custom">
        <label for="reservation-date" class="form-label">指定日（日本時間）</label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <input type="date" name="date" id="reservation-date" value="{{ $date }}" required
                @class(['form-control w-auto mw-100', 'is-invalid' => $filterErrors->has('date')])
                @if ($filterErrors->has('date')) aria-invalid="true" aria-describedby="date-error" @endif>
            <button type="submit" class="btn btn-primary">指定日を表示</button>
        </div>
        @if ($filterErrors->has('date'))
            <p id="date-error" class="invalid-feedback d-block" role="alert">{{ $filterErrors->first('date') }}</p>
        @endif
        @if ($filterErrors->has('day'))
            <p class="text-danger mt-2" role="alert">{{ $filterErrors->first('day') }}</p>
        @endif
    </form>

    @if ($reservations !== null)
        <section class="card mb-4" aria-labelledby="hotel-availability-heading">
            <div class="card-body">
                <h2 id="hotel-availability-heading" class="h5">ホテルの空室数（対象日の最少）</h2>
                <p class="mb-1">{{ $targetDay->format('Y年m月d日') }}（日本時間）</p>
                <p class="mb-0"><strong>空室 {{ $availableHotelRooms }}室</strong> / 総室数 {{ $hotelCapacity }}室</p>
            </div>
        </section>

        <h2 class="h4 mb-3">{{ $targetDay->format('Y年m月d日') }}の予約（日本時間）</h2>
        @if ($reservations->total() === 0)
            <p>対象日の予約はありません。</p>
        @else
            <div class="table-responsive mb-3">
                <table class="table table-bordered bg-white align-middle">
                    <thead>
                        <tr>
                            <th scope="col">ペット名</th>
                            <th scope="col" class="reservation-care-column">アレルギー・投薬</th>
                            <th scope="col">ワクチン有効期限</th>
                            <th scope="col">飼い主名</th>
                            <th scope="col">メニュー名</th>
                            <th scope="col">開始日時</th>
                            <th scope="col">終了日時</th>
                            <th scope="col">お迎え予定日時</th>
                            <th scope="col">ステータス</th>
                            <th scope="col">ご希望・備考</th>
                            <th scope="col">変更履歴</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reservations as $reservation)
                            <tr>
                                <th scope="row">
                                    {{ $reservation->pet->name }}
                                    <a class="d-block fw-normal" href="{{ route('admin.pets.record', ['pet' => $reservation->pet] + $listFilters) }}"
                                        aria-label="{{ $reservation->pet->name }}のカルテ">カルテ</a>
                                </th>
                                <td>
                                    @include('admin.pets.care-notes', ['pet' => $reservation->pet])
                                </td>
                                <td>@include('pets.vaccine-expiry', ['pet' => $reservation->pet])</td>
                                <td>{{ $reservation->pet->user->name }}</td>
                                <td>{{ $reservation->menu->name }}</td>
                                <td class="text-nowrap">{{ $reservation->start_at->timezone($timezone)->format('Y/m/d H:i') }}</td>
                                <td class="text-nowrap">{{ $reservation->end_at->timezone($timezone)->format('Y/m/d H:i') }}</td>
                                <td class="text-nowrap">{{ $reservation->pickup_at?->timezone($timezone)->format('Y/m/d H:i') ?? '—' }}</td>
                                <td>
                                    <span @class(['badge text-wrap', 'text-bg-secondary' => $reservation->status === \App\Models\Reservation::STATUS_CANCELLED, 'text-bg-light' => $reservation->status !== \App\Models\Reservation::STATUS_CANCELLED])>
                                        {{ \App\Models\Reservation::STATUS_LABELS[$reservation->status] ?? '不明' }}
                                    </span>
                                    @if ($statusOptions = $reservation->adminStatusOptions())
                                        <form method="POST" action="{{ route('admin.reservations.status.update', ['reservation' => $reservation] + $listFilters) }}"
                                            class="mt-2 d-flex flex-wrap gap-2" data-reservation-status-form
                                            data-pet-name="{{ $reservation->pet->name }}"
                                            data-start-at="{{ $reservation->start_at->timezone($timezone)->format('Y/m/d H:i') }}"
                                            data-end-at="{{ $reservation->end_at->timezone($timezone)->format('Y/m/d H:i') }}"
                                            data-current-status="{{ \App\Models\Reservation::STATUS_LABELS[$reservation->status] }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="from_status" value="{{ $reservation->status }}">
                                            <label for="status-{{ $reservation->id }}" class="visually-hidden">{{ $reservation->pet->name }}の変更先</label>
                                            <select id="status-{{ $reservation->id }}" name="status" class="form-select form-select-sm w-auto" required>
                                                <option value="">変更先を選択</option>
                                                @foreach ($statusOptions as $status)
                                                    <option value="{{ $status }}">{{ \App\Models\Reservation::STATUS_LABELS[$status] }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-outline-primary" disabled>確認</button>
                                        </form>
                                    @endif
                                </td>
                                <td>
                                    <div class="reservation-note reservation-note-in-table">{{ filled($reservation->note) ? $reservation->note : '備考なし' }}</div>
                                    @if ($reservation->cut_image_path !== null)
                                        <a href="{{ route('reservations.cut-image', $reservation) }}" class="d-inline-block mt-2">カットイメージの参考画像を表示</a>
                                    @endif
                                </td>
                                <td>
                                    <details>
                                        <summary>変更履歴</summary>
                                        <ul class="list-unstyled mb-0">
                                            @forelse ($reservation->statusHistories as $history)
                                                <li class="mt-2">
                                                    <time datetime="{{ $history->changed_at->toIso8601String() }}" class="text-nowrap">{{ $history->changed_at->timezone($timezone)->format('Y/m/d H:i') }}</time><br>
                                                    {{ \App\Models\Reservation::STATUS_LABELS[$history->from_status] ?? '不明' }} → {{ \App\Models\Reservation::STATUS_LABELS[$history->to_status] ?? '不明' }}<br>
                                                    {{ $history->changedBy->name }}
                                                </li>
                                            @empty
                                                <li class="mt-2">変更履歴はありません。</li>
                                            @endforelse
                                        </ul>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <dialog id="reservation-status-dialog" class="reservation-status-dialog rounded border shadow p-4" aria-labelledby="reservation-status-dialog-title">
                <h2 id="reservation-status-dialog-title" class="h5 mb-3">予約ステータスの変更確認</h2>
                <dl>
                    <dt>ペット名</dt>
                    <dd data-confirm-pet></dd>
                    <dt>予約日時（日本時間）</dt>
                    <dd data-confirm-time></dd>
                    <dt>変更前 → 変更後</dt>
                    <dd data-confirm-status></dd>
                </dl>
                <form method="dialog" class="d-flex flex-wrap gap-2 justify-content-end">
                    <button type="submit" value="cancel" class="btn btn-outline-primary" autofocus>閉じる</button>
                    <button type="submit" value="confirm" class="btn btn-primary">変更を確定</button>
                </form>
            </dialog>
            {{ $reservations->links() }}
        @endif
    @endif

    <a href="{{ route('admin.index') }}" class="btn btn-outline-primary">管理トップへ戻る</a>
@endsection
