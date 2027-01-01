<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

// 予約情報としてまとめて保存できる項目
#[Fillable([
    'pet_id',
    'menu_id',
    'start_at',
    'end_at',
    'pickup_at',
    'status',
    'note',
    'cut_image_path',
])]
class Reservation extends Model
{
    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_ARRIVED = 'arrived';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_CONFIRMED => '予約確定',
        self::STATUS_ARRIVED => '来店済み',
        self::STATUS_COMPLETED => '完了',
        self::STATUS_CANCELLED => 'キャンセル済み',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'pickup_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function overlapping(Builder $query, string $start, string $end): void
    {
        $query->where('start_at', '<', $end)->where('end_at', '>', $start);
    }

    #[Scope]
    protected function notCancelled(Builder $query): void
    {
        $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    #[Scope]
    protected function forHotel(Builder $query): void
    {
        $query->whereHas('menu', fn ($query) => $query->where('type', Menu::TYPE_HOTEL));
    }

    #[Scope]
    protected function eligibleForCareRecord(Builder $query): void
    {
        $query->whereIn('status', [self::STATUS_ARRIVED, self::STATUS_COMPLETED]);
    }

    public function canBeCancelledByOwner(CarbonInterface $now): bool
    {
        return $this->status === self::STATUS_CONFIRMED && $this->start_at->isAfter($now);
    }

    /** @return list<string> */
    public function adminStatusOptions(): array
    {
        return match ($this->status) {
            self::STATUS_CONFIRMED => [self::STATUS_ARRIVED, self::STATUS_CANCELLED],
            self::STATUS_ARRIVED => [self::STATUS_COMPLETED],
            default => [],
        };
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class)->orderByDesc('changed_at')->orderByDesc('id');
    }

    public function careRecords(): HasMany
    {
        return $this->hasMany(CareRecord::class);
    }

    // 呼び出し側のトランザクションで予約と履歴を保存する。
    public function recordStatusChange(string $status, User $actor, CarbonInterface $changedAt): void
    {
        $history = $this->statusHistories()->make([
            'changed_by_user_id' => $actor->getKey(),
            'from_status' => $this->status,
            'to_status' => $status,
            'changed_at' => $changedAt->copy()->utc(),
        ]);

        $this->status = $status;
        if (! $this->save() || ! $history->save()) {
            throw new RuntimeException('Could not record the reservation status change.');
        }
    }

    // この予約のペットを取得。削除済みのペットも履歴で参照
    public function pet(): BelongsTo
    {
        return $this->belongsTo(Pet::class)->withTrashed();
    }

    // この予約のメニューを取得
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }
}
