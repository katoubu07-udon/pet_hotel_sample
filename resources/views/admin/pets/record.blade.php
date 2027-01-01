@extends('layouts.app', ['pageTitle' => $pet->name.'のカルテ'])

@section('content')
    <h1 class="h2 mb-3 text-break">{{ $pet->name }}のカルテ</h1>
    <a href="{{ route('admin.reservations.index', $listFilters) }}" class="btn btn-outline-primary mb-4">予約一覧に戻る</a>

    @if ($pet->trashed())
        <p class="alert alert-secondary">飼い主側で削除済み</p>
    @endif

    <section class="mb-4" aria-labelledby="pet-care-heading">
        <h2 id="pet-care-heading" class="h4">アレルギー・投薬</h2>
        <p class="text-body-secondary small mb-2">現在のペット登録情報です。</p>
        @include('admin.pets.care-notes')
    </section>

    <div class="card surface-card mb-4">
        <div class="card-body">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="d-flex align-items-center justify-content-center bg-light rounded overflow-hidden" style="height: 240px;">
                        @if ($hasPhoto)
                            <img src="{{ route('admin.pets.photo', $pet) }}" alt="{{ $pet->name }}の写真"
                                class="w-100 h-100 object-fit-contain">
                        @else
                            <span class="text-secondary">{{ $pet->photo_path ? '写真を表示できません' : '写真は未登録' }}</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-8">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">飼い主名</dt>
                        <dd class="col-sm-8 text-break">{{ filled($pet->user->name) ? $pet->user->name : '未登録' }}</dd>
                        @include('pets.profile-fields', ['showCareFields' => false])
                    </dl>
                </div>
            </div>
        </div>
    </div>

    @include('admin.pets.care-records')

    <h2 class="h4 mb-3">予約履歴（日本時間）</h2>
    @if ($reservations->isEmpty())
        <p>表示する予約履歴はありません。</p>
    @else
        <div class="table-responsive mb-3">
            <table class="table table-bordered bg-white align-middle">
                <thead>
                    <tr>
                        <th scope="col">メニュー</th>
                        <th scope="col">開始日時</th>
                        <th scope="col">終了日時</th>
                        <th scope="col">お迎え予定日時</th>
                        <th scope="col">ステータス</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <th scope="row">{{ $reservation->menu->name }}</th>
                            <td class="text-nowrap">{{ $reservation->start_at->timezone($timezone)->format('Y/m/d H:i') }}</td>
                            <td class="text-nowrap">{{ $reservation->end_at->timezone($timezone)->format('Y/m/d H:i') }}</td>
                            <td class="text-nowrap">{{ $reservation->pickup_at?->timezone($timezone)->format('Y/m/d H:i') ?? '未登録' }}</td>
                            <td>
                                <span @class(['badge', 'text-wrap', 'text-bg-secondary' => $reservation->status === \App\Models\Reservation::STATUS_CANCELLED, 'text-bg-light' => $reservation->status !== \App\Models\Reservation::STATUS_CANCELLED])>
                                    {{ \App\Models\Reservation::STATUS_LABELS[$reservation->status] ?? '不明' }}
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    {{ $reservations->links() }}
@endsection
