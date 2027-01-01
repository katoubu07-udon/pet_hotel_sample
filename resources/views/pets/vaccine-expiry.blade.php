@use('App\Support\VaccineExpiryStatus')

@php
    $expiresAt = $pet->vaccine_expires_at;
    $expiryStatus = VaccineExpiryStatus::forDate($expiresAt);
    $dueSoon = in_array($expiryStatus, [VaccineExpiryStatus::DueToday, VaccineExpiryStatus::DueSoon], true);
@endphp

<div @class([
    'rounded px-2 py-1 vaccine-expiry--expired' => $expiryStatus === VaccineExpiryStatus::Expired,
    'rounded px-2 py-1 vaccine-expiry--due-soon' => $dueSoon,
])>
    @if ($expiryStatus === VaccineExpiryStatus::Unregistered)
        <span class="d-block">期限未登録</span>
        <span class="small text-body-secondary">有効期限を確認して登録してください</span>
    @else
        @if ($expiryStatus === VaccineExpiryStatus::Expired)
            <strong class="d-block">期限切れ</strong>
        @elseif ($dueSoon)
            <strong class="d-block">期限が近い</strong>
        @endif
        <time datetime="{{ $expiresAt->toDateString() }}" class="text-nowrap">{{ $expiresAt->toDateString() }}</time>
        @if ($expiryStatus === VaccineExpiryStatus::DueToday)
            <span class="small">（本日期限）</span>
        @endif
    @endif
</div>
@if ($canEditVaccine ?? false)
    <a href="{{ route('pets.edit', $pet) }}#vaccine_expires_at" class="d-inline-block small mt-1"
        aria-label="{{ $pet->name }}のワクチン有効期限を更新">有効期限を更新</a>
@endif
