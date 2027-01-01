@extends('layouts.app', ['pageTitle' => 'ペット情報の編集'])

@section('content')
    <h1 class="h2 mb-4">ペット情報の編集</h1>
    <form method="POST" action="{{ route('pets.update', $pet) }}" enctype="multipart/form-data" class="card card-body surface-card">
        @csrf
        @method('PATCH')
        <div class="mb-3">
            <span class="form-label d-block">現在の写真</span>
            @if ($pet->photo_path)
                <img src="{{ route('pets.photo', $pet) }}" alt="{{ $pet->name }}の写真" style="width: 120px; height: 120px; object-fit: contain;">
            @else
                <span class="bi bi-image text-secondary fs-2" role="img" aria-label="写真なし"></span>
            @endif
        </div>
        <div class="mb-3">
            <label for="photo" class="form-label">新しい写真（任意）</label>
            <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="form-control @error('photo') is-invalid @enderror" aria-describedby="photo-help @error('photo') photo-error @enderror" @error('photo') aria-invalid="true" @enderror>
            <div id="photo-help" class="form-text">選択しなければ現在の写真が残ります。JPEG・PNG・WebP、2MB以内、縦横4096ピクセル以内。入力エラーが出た場合は写真を選び直してください。</div>
            @error('photo') <div id="photo-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        @foreach (['name' => '名前（必須）', 'breed' => '犬種'] as $field => $label)
            <div class="mb-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="100" @if ($field === 'name') required @endif value="{{ old($field, $pet->$field) }}" class="form-control @error($field) is-invalid @enderror" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                @error($field) <div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        @endforeach
        <div class="mb-3">
            <label for="gender" class="form-label">性別</label>
            <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror" @error('gender') aria-invalid="true" aria-describedby="gender-error" @enderror>
                <option value="">選択しない</option>
                @foreach (\App\Models\Pet::GENDERS as $value => $label)
                    <option value="{{ $value }}" @selected(old('gender', $pet->gender) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('gender') <div id="gender-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="birthday" class="form-label">誕生日</label>
            <input id="birthday" name="birthday" type="date" value="{{ old('birthday', $pet->birthday?->format('Y-m-d')) }}" class="form-control @error('birthday') is-invalid @enderror" @error('birthday') aria-invalid="true" aria-describedby="birthday-error" @enderror>
            @error('birthday') <div id="birthday-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="mb-3">
            <label for="weight" class="form-label">体重（kg）</label>
            <input id="weight" name="weight" type="number" min="0.01" max="9999.99" step="0.01" value="{{ old('weight', $pet->weight) }}" class="form-control @error('weight') is-invalid @enderror" @error('weight') aria-invalid="true" aria-describedby="weight-error" @enderror>
            @error('weight') <div id="weight-error" class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        @foreach (['personality' => '性格', 'food' => '食事', 'allergy' => 'アレルギー', 'medication_notes' => '投薬メモ'] as $field => $label)
            <div class="mb-3">
                <label for="{{ $field }}" class="form-label">{{ $label }}</label>
                <textarea id="{{ $field }}" name="{{ $field }}" @if ($field !== 'medication_notes') maxlength="2000" @endif rows="3" class="form-control @error($field) is-invalid @enderror" @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>{{ old($field, $pet->$field) }}</textarea>
                @error($field) <div id="{{ $field }}-error" class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        @endforeach
        @include('pets.vaccine-fields')
        <div><button type="submit" class="btn btn-primary">保存する</button> <a href="{{ route('pets.show', $pet) }}" class="btn btn-outline-secondary">詳細に戻る</a></div>
    </form>
@endsection
