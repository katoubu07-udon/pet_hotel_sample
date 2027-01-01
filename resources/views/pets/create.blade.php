@extends('layouts.app', ['pageTitle' => 'ペット登録'])

@section('content')
    <h1 class="h2 mb-4">ペット登録</h1>
    <form method="POST" action="{{ route('pets.store') }}" enctype="multipart/form-data" class="card card-body shadow-sm">
        {{-- 不正な送信を防ぐためのトークン --}}
        @csrf
        <div class="mb-3">
            <label for="name" class="form-label">名前（必須）</label>
            <input id="name" name="name" type="text" maxlength="100" required value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
            @error('name') <div id="name-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="breed" class="form-label">犬種</label>
            <input id="breed" name="breed" type="text" maxlength="100" value="{{ old('breed') }}" class="form-control @error('breed') is-invalid @enderror" @error('breed') aria-invalid="true" aria-describedby="breed-error" @enderror>
            @error('breed') <div id="breed-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="gender" class="form-label">性別</label>
            <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror" @error('gender') aria-invalid="true" aria-describedby="gender-error" @enderror>
                <option value="">選択しない</option>
                @foreach (\App\Models\Pet::GENDERS as $value => $label)
                    <option value="{{ $value }}" @selected(old('gender') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('gender') <div id="gender-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="birthday" class="form-label">誕生日</label>
            <input id="birthday" name="birthday" type="date" value="{{ old('birthday') }}" class="form-control @error('birthday') is-invalid @enderror" @error('birthday') aria-invalid="true" aria-describedby="birthday-error" @enderror>
            @error('birthday') <div id="birthday-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="weight" class="form-label">体重（kg）</label>
            <input id="weight" name="weight" type="number" min="0.01" max="9999.99" step="0.01" value="{{ old('weight') }}" class="form-control @error('weight') is-invalid @enderror" @error('weight') aria-invalid="true" aria-describedby="weight-error" @enderror>
            @error('weight') <div id="weight-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        {{-- 文章で記録する項目 --}}
        @foreach (['personality' => '性格', 'food' => '食事', 'allergy' => 'アレルギー'] as $field => $label)
            <div class="mb-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <textarea id="{{ $field }}" name="{{ $field }}" maxlength="2000" rows="3" class="form-control @error($field) is-invalid @enderror" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ old($field) }}</textarea>
                @error($field) <div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        @endforeach
        @include('pets.vaccine-fields', ['pet' => null])
        <div class="mb-3">
            <label for="photo" class="form-label">写真（任意）</label>
            <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="form-control @error('photo') is-invalid @enderror" aria-describedby="photo-help @error('photo') photo-error @enderror" @error('photo') aria-invalid="true" @enderror>
            <div id="photo-help" class="form-text">JPEG・PNG・WebP、2MB以内、縦横4096ピクセル以内。入力エラーが出た場合は写真を選び直してください。</div>
            @error('photo') <div id="photo-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div><button type="submit" class="btn btn-primary">登録する</button> <a href="{{ route('pets.index') }}" class="btn btn-outline-secondary">一覧へ戻る</a></div>
    </form>
@endsection
