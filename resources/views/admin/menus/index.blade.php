@extends('layouts.app', ['pageTitle' => 'メニュー管理'])

@section('content')
    <h1 class="h2 mb-4">メニュー管理</h1>
    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
    @endif
    @if ($errors->has('menu'))
        <p class="alert alert-danger" role="alert">{{ $errors->first('menu') }}</p>
    @endif
    <p><a href="{{ route('admin.menus.create') }}" class="btn btn-primary">メニューを新規登録</a></p>

    @if ($menus->isEmpty())
        <p>登録済みのメニューはありません。</p>
    @else
        <div class="table-responsive mb-3" role="region" aria-label="登録済みメニュー" tabindex="0">
            <table class="table table-bordered bg-white align-top admin-menu-table">
                <thead>
                    <tr>
                        <th scope="col" class="admin-menu-summary-column">メニュー</th>
                        <th scope="col" class="admin-menu-details-column">料金・所要時間・定員</th>
                        <th scope="col">掲載状態・操作</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($menus as $menu)
                        @php($isHotel = $menu->type === \App\Models\Menu::TYPE_HOTEL)
                        <tr>
                            <th scope="row" class="fw-normal">
                                <div class="fw-semibold">{{ $menu->name }}</div>
                                <div class="small text-body-secondary">{{ \App\Models\Menu::TYPES[$menu->type] ?? '不明' }}</div>
                                @if (filled($menu->description))
                                    <p class="small mb-0 mt-2">{{ str($menu->description)->squish()->limit(72, '…') }}</p>
                                @endif
                            </th>
                            <td>
                                <dl class="admin-menu-details mb-0">
                                    <div>
                                        <dt>料金</dt>
                                        <dd>{{ $menu->priceLabel() }}</dd>
                                    </div>
                                    @unless ($isHotel)
                                        <div>
                                            <dt>所要時間</dt>
                                            <dd>{{ $menu->durationLabel() ?? '未設定' }}</dd>
                                        </div>
                                    @endunless
                                    <div>
                                        <dt>{{ $isHotel ? '総室数' : '定員' }}</dt>
                                        <dd>
                                            @if ($isHotel)
                                                {{ \App\Services\ReserveSlot::HOTEL_CAPACITY }}室
                                                <small class="d-block text-body-secondary">全ホテル共通</small>
                                            @else
                                                {{ $menu->capacity }}頭
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            </td>
                            <td>
                                <span @class(['badge rounded-pill text-wrap mb-2', 'bg-success-subtle text-success-emphasis' => $menu->is_active, 'bg-secondary-subtle text-secondary-emphasis' => ! $menu->is_active])>{{ $menu->is_active ? '掲載中' : '掲載停止' }}</span>
                                <div class="admin-menu-actions d-flex flex-wrap gap-2">
                                    <a href="{{ route('admin.menus.edit', $menu) }}" class="btn btn-sm btn-outline-primary" aria-label="{{ $menu->name }}を編集（説明全文）">編集</a>
                                    @if ($menu->reservations_count === 0)
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#delete-menu-{{ $menu->id }}">削除</button>
                                    @elseif ($menu->is_active)
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#end-menu-{{ $menu->id }}">掲載を終了する</button>
                                    @endif
                                </div>
                                @if ($menu->reservations_count > 0)
                                    <small class="d-block text-body-secondary mt-2">予約履歴あり</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @foreach ($menus as $menu)
            @if ($menu->reservations_count === 0)
                <div class="modal fade" id="delete-menu-{{ $menu->id }}" tabindex="-1" aria-labelledby="delete-menu-label-{{ $menu->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="delete-menu-label-{{ $menu->id }}">メニューを削除しますか</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="閉じる"></button>
                            </div>
                            <div class="modal-body">
                                <p>対象：<strong>{{ $menu->name }}</strong></p>
                                <p class="mb-0">確認後、このメニューを物理削除します。予約履歴が追加されていた場合は削除せず、掲載終了をご案内します。</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">キャンセル</button>
                                <form method="POST" action="{{ route('admin.menus.destroy', $menu) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger">削除する</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @elseif ($menu->is_active)
                <div class="modal fade" id="end-menu-{{ $menu->id }}" tabindex="-1" aria-labelledby="end-menu-label-{{ $menu->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="end-menu-label-{{ $menu->id }}">掲載を終了しますか</h2>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="閉じる"></button>
                            </div>
                            <div class="modal-body">
                                <p>対象：<strong>{{ $menu->name }}</strong></p>
                                <p class="mb-0">確認後、会員向け一覧と新規予約の選択肢から非表示にします。既存予約と予約日時は維持します。</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">キャンセル</button>
                                <form method="POST" action="{{ route('admin.menus.end', $menu) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-secondary">掲載を終了する</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        @endforeach
        {{ $menus->links() }}
    @endif
    <a href="{{ route('admin.index') }}" class="btn btn-outline-primary">管理トップへ戻る</a>
@endsection
