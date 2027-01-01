<section class="mb-4" aria-labelledby="care-records-heading">
    <h2 id="care-records-heading" class="h4 mb-3">施術・お預かり記録</h2>

    @if (session('success'))
        <p class="alert alert-success" role="status">{{ session('success') }}</p>
    @endif

    @if ($recordableReservations->isEmpty())
        <p>記録を追加できるのは、来店済みまたは完了の予約です。</p>
        @foreach ($errors->all() as $error)
            <p class="alert alert-danger" role="alert">{{ $error }}</p>
        @endforeach
    @else
        <form method="POST" action="{{ route('admin.pets.care-records.store', ['pet' => $pet] + $listFilters) }}" class="card mb-4">
            @csrf
            <div class="card-body">
                <div class="mb-3">
                    <label for="care-reservation-id" class="form-label">対象の予約</label>
                    <select id="care-reservation-id" name="reservation_id" required class="form-select @error('reservation_id') is-invalid @enderror"
                        @error('reservation_id') aria-invalid="true" aria-describedby="care-reservation-error" @enderror>
                        <option value="">予約を選択</option>
                        @foreach ($recordableReservations as $reservation)
                            <option value="{{ $reservation->id }}" @selected(old('reservation_id') == $reservation->id)>
                                {{ $reservation->start_at->timezone($timezone)->format('Y/m/d H:i') }} — {{ $reservation->menu->name }}（{{ \App\Models\Reservation::STATUS_LABELS[$reservation->status] }}）
                            </option>
                        @endforeach
                    </select>
                    @error('reservation_id') <div id="care-reservation-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label for="care-recorded-at" class="form-label">対応日時（日本時間）</label>
                    <input id="care-recorded-at" name="recorded_at" type="datetime-local" required
                        value="{{ is_string(old('recorded_at')) ? old('recorded_at') : '' }}"
                        class="form-control @error('recorded_at') is-invalid @enderror"
                        @error('recorded_at') aria-invalid="true" aria-describedby="care-recorded-at-error" @enderror>
                    @error('recorded_at') <div id="care-recorded-at-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="mb-3">
                    <label for="care-content" class="form-label">記録本文</label>
                    <textarea id="care-content" name="content" rows="5" required class="form-control @error('content') is-invalid @enderror"
                        aria-describedby="care-content-help{{ $errors->has('content') ? ' care-content-error' : '' }}"
                        @error('content') aria-invalid="true" @enderror>{{ is_string(old('content')) ? old('content') : '' }}</textarea>
                    <div id="care-content-help" class="form-text">5000文字以内で入力してください。</div>
                    @error('content') <div id="care-content-error" class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <button type="submit" class="btn btn-primary">記録を保存</button>
            </div>
        </form>
    @endif

    @forelse ($careRecords as $careRecord)
        <article class="card mb-3">
            <div class="card-body">
                <h3 class="h5">{{ $careRecord->reservation->menu->name }}</h3>
                <dl class="row mb-2">
                    <dt class="col-sm-3">予約日時</dt>
                    <dd class="col-sm-9">{{ $careRecord->reservation->start_at->timezone($timezone)->format('Y/m/d H:i') }} ～ {{ $careRecord->reservation->end_at->timezone($timezone)->format('Y/m/d H:i') }}</dd>
                    <dt class="col-sm-3">対応日時（日本時間）</dt>
                    <dd class="col-sm-9"><time datetime="{{ $careRecord->recorded_at->toIso8601String() }}">{{ $careRecord->recorded_at->timezone($timezone)->format('Y/m/d H:i') }}</time></dd>
                    <dt class="col-sm-3">記録者</dt>
                    <dd class="col-sm-9 text-break">{{ $careRecord->createdBy->name }}</dd>
                </dl>
                <p class="care-record-content mb-0" style="white-space: pre-wrap;">{{ $careRecord->content }}</p>
            </div>
        </article>
    @empty
        <p>表示する施術・お預かり記録はありません。</p>
    @endforelse
    {{ $careRecords->links() }}
</section>
