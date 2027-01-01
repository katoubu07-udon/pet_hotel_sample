@extends('layouts.app', ['pageTitle' => '自分のペット'])

@section('content')
    <h1 class="h2 mb-4">自分のペット</h1>
    @if (session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    <p><a href="{{ route('pets.create') }}" class="btn btn-primary">ペットを登録</a></p>
    @if ($pets->isEmpty())
        <p>ペットはまだ登録されていません。「ペットを登録」から登録できます。</p>
    @else
        <div class="table-responsive">
            <table class="table table-bordered bg-white">
                <thead>
                    <tr>
                        <th scope="col">写真</th>
                        <th scope="col">名前</th>
                        <th scope="col">犬種</th>
                        <th scope="col">性別</th>
                        <th scope="col">体重</th>
                        <th scope="col">ワクチン有効期限</th>
                        <th scope="col">詳細</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pets as $pet)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center justify-content-center bg-light rounded" style="width: 80px; max-width: 100%; height: 80px;">
                                    @if ($pet->photo_path)
                                        <img src="{{ route('pets.photo', $pet) }}" alt="{{ $pet->name }}の写真" style="width: 100%; height: 100%; object-fit: contain;">
                                    @else
                                        <span class="bi bi-image text-secondary fs-2" role="img" aria-label="写真なし"></span>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $pet->name }}</td>
                            <td>{{ $pet->breed ?? '未登録' }}</td>
                            <td>{{ \App\Models\Pet::GENDERS[$pet->gender] ?? '未登録' }}</td>
                            <td>{{ $pet->weight !== null ? $pet->weight.' kg' : '未登録' }}</td>
                            <td>@include('pets.vaccine-expiry', ['canEditVaccine' => true])</td>
                            <td><a href="{{ route('pets.show', $pet) }}" class="btn btn-outline-primary" aria-label="{{ $pet->name }}の詳細を見る">詳細を見る</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $pets->links() }}
    @endif
    <a href="{{ route('home') }}">トップページへ戻る</a>
@endsection
