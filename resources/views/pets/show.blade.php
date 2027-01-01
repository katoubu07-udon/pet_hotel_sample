@extends('layouts.app', ['pageTitle' => $pet->name.'の詳細'])

@section('content')
    <h1 class="h2 mb-4">{{ $pet->name }}の詳細</h1>
    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    <div class="card surface-card mb-4">
        <div class="card-body">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="d-flex align-items-center justify-content-center bg-light rounded overflow-hidden" style="height: 240px;">
                        @if ($pet->photo_path)
                            <img src="{{ route('pets.photo', $pet) }}" alt="{{ $pet->name }}の写真" style="width: 100%; height: 100%; object-fit: contain;">
                        @else
                            <span class="bi bi-image text-secondary fs-2" role="img" aria-label="写真なし"></span>
                        @endif
                    </div>
                </div>
                <div class="col-md-8">
                    <dl class="row mb-0">
                        @include('pets.profile-fields', ['canEditVaccine' => true])
                    </dl>
                </div>
            </div>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('pets.edit', $pet) }}" class="btn btn-primary">編集する</a>
        <a href="{{ route('pets.index') }}" class="btn btn-outline-primary">ペット一覧に戻る</a>
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#delete-pet-modal">ペットを削除</button>
    </div>

    <div class="modal fade" id="delete-pet-modal" tabindex="-1" aria-labelledby="delete-pet-title" aria-describedby="delete-pet-description" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('pets.destroy', $pet) }}" class="modal-content">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h2 class="modal-title h5" id="delete-pet-title">ペットを削除しますか？</h2>
                </div>
                <div class="modal-body">
                    <p class="mb-0 text-break" id="delete-pet-description">「{{ $pet->name }}」を削除します。削除後はペット一覧に表示されなくなります。</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">キャンセル</button>
                    <button type="submit" class="btn btn-danger">削除する</button>
                </div>
            </form>
        </div>
    </div>
@endsection
