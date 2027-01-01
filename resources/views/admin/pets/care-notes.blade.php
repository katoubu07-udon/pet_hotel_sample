<div class="d-flex flex-column gap-2">
    @foreach ([
        ['アレルギー', 'exclamation-triangle', 'allergy', $pet->allergy],
        ['投薬', 'capsule', 'medication', $pet->medication_notes],
    ] as [$label, $icon, $type, $value])
        @php($registered = filled($value))
        <p @class(['mb-0', 'pet-care-note pet-care-note--'.$type => $registered, 'small text-body-secondary' => ! $registered])>
            <strong><i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}：</strong>{{ $registered ? '' : '未登録' }}
            @if ($registered)
                <span class="pet-care-note__value d-block">{{ $value }}</span>
            @endif
        </p>
    @endforeach
</div>
