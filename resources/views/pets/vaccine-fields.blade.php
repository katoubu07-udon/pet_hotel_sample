<div class="mb-3">
    <label for="vaccine_date" class="form-label">ワクチン接種日</label>
    <input id="vaccine_date" name="vaccine_date" type="date" value="{{ old('vaccine_date', $pet?->vaccine_date?->format('Y-m-d')) }}"
        class="form-control @error('vaccine_date') is-invalid @enderror"
        @error('vaccine_date') aria-invalid="true" aria-describedby="vaccine_date-error" @enderror>
    @error('vaccine_date') <div id="vaccine_date-error" class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="mb-3">
    <label for="vaccine_expires_at" class="form-label">ワクチン有効期限（任意）</label>
    <input id="vaccine_expires_at" name="vaccine_expires_at" type="date" value="{{ old('vaccine_expires_at', $pet?->vaccine_expires_at?->format('Y-m-d')) }}"
        class="form-control @error('vaccine_expires_at') is-invalid @enderror"
        aria-describedby="vaccine_expires_at-help{{ $errors->has('vaccine_expires_at') ? ' vaccine_expires_at-error' : '' }}"
        @error('vaccine_expires_at') aria-invalid="true" @enderror>
    <div id="vaccine_expires_at-help" class="form-text">証明書などに記載された有効期限を入力してください</div>
    @error('vaccine_expires_at') <div id="vaccine_expires_at-error" class="invalid-feedback">{{ $message }}</div> @enderror
</div>
