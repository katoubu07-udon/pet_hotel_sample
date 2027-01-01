@foreach ([
    '名前' => $pet->name,
    '犬種' => $pet->breed,
    '性別' => \App\Models\Pet::GENDERS[$pet->gender] ?? null,
    '誕生日' => $pet->birthday?->format('Y-m-d'),
    '体重' => $pet->weight !== null ? $pet->weight.' kg' : null,
    '性格' => $pet->personality,
    '食事' => $pet->food,
    ...(($showCareFields ?? true) ? [
        'アレルギー' => $pet->allergy,
        '投薬メモ' => $pet->medication_notes,
    ] : []),
    'ワクチン接種日' => $pet->vaccine_date?->format('Y-m-d'),
] as $label => $value)
    <dt class="col-sm-4">{{ $label }}</dt>
    <dd class="col-sm-8 text-break" style="white-space: pre-wrap;">{{ filled($value) ? $value : '未登録' }}</dd>
@endforeach
<dt class="col-sm-4">ワクチン有効期限</dt>
<dd class="col-sm-8">@include('pets.vaccine-expiry')</dd>
