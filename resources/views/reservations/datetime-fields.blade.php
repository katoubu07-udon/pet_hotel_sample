@php
    $previous = $input[$field] ?? null;
    $parts = $input[$field.'_parts'] ?? null;
    if ($parts === null && is_string($previous) && preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})T([0-9]{2}):([0-9]{2})\z/', $previous, $matches)) {
        $parts = ['date' => $matches[1], 'hour' => $matches[2], 'minute' => $matches[3]];
    }
    $date = $parts['date'] ?? '';
    $hourValue = $parts['hour'] ?? '';
    $minuteValue = $parts['minute'] ?? '';
    $minuteOptions = range(0, 59, \App\Support\ReservationHours::MINUTE_STEP);
    $hourChoices = $bounds === null ? [] : range(intdiv($bounds['first'], 60), intdiv($bounds['last'], 60));
    $formatted = fn ($number) => sprintf('%02d', $number);
    $selectedHour = in_array($hourValue, array_map($formatted, $hourChoices), true) ? $hourValue : '';
    $minuteChoices = $selectedHour === '' ? [] : array_filter($minuteOptions, function ($minute) use ($bounds, $selectedHour) {
        $time = (int) $selectedHour * 60 + $minute;

        return $time >= $bounds['first'] && $time <= $bounds['last'];
    });
    $selectedMinute = in_array($minuteValue, array_map($formatted, $minuteChoices), true) ? $minuteValue : '';
    $timeNeedsReview = $hourValue !== $selectedHour || $minuteValue !== $selectedMinute;
    $hasError = $errors->has($field);
    $describedBy = $field.'-help'.($hasError ? ' '.$field.'-error' : '');
@endphp

<fieldset class="mb-3" id="{{ $field }}-fields" @if ($field === 'pickup_at' && $bounds !== null) data-time-first="{{ $bounds['first'] }}" data-time-last="{{ $bounds['last'] }}" @endif @if (! $enabled) hidden disabled @endif>
    <legend class="form-label fs-6">{{ $label }}（日本時間）</legend>
    <div class="row g-2">
        <div class="col-12 col-sm-6">
            <label for="{{ $field }}-date" class="form-label">日付</label>
            <input id="{{ $field }}-date" name="{{ $field }}_parts[date]" type="date"
                @if ($minimumDate) min="{{ $minimumDate }}" @endif value="{{ is_string($date) ? $date : '' }}" required
                class="form-control @if ($hasError) is-invalid @endif" aria-describedby="{{ $describedBy }}" @if ($hasError) aria-invalid="true" @endif>
        </div>
        @foreach ([
            'hour' => ['時', range(0, 23), $hourChoices, $selectedHour],
            'minute' => ['分', $minuteOptions, $minuteChoices, $selectedMinute],
        ] as $part => [$partLabel, $options, $choices, $selected])
            <div class="col-6 col-sm-3">
                <label for="{{ $field }}-{{ $part }}" class="form-label">{{ $partLabel }}</label>
                <select id="{{ $field }}-{{ $part }}" name="{{ $field }}_parts[{{ $part }}]" required
                    class="form-select @if ($hasError) is-invalid @endif" aria-describedby="{{ $describedBy }}" @if ($hasError) aria-invalid="true" @endif>
                    <option value="">選択してください</option>
                    @foreach ($options as $number)
                        @php($value = sprintf('%02d', $number))
                        @php($optionState = in_array($number, $choices, true) ? ($selected === $value ? ' selected' : '') : ' disabled hidden')
                        <option value="{{ $value }}"{{ $optionState }}>{{ $value }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
    </div>
    <p id="{{ $field }}-help" class="form-text mb-0">{{ $help }}</p>
    <p data-time-review class="form-text text-danger mb-0" aria-live="polite" @unless ($timeNeedsReview) hidden @endunless>前の時刻は選べません。時刻を選び直してください。</p>
    @error($field) <p id="{{ $field }}-error" class="invalid-feedback d-block">{{ $message }}</p> @enderror
</fieldset>
