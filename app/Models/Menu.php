<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// メニュー情報としてまとめて保存できる項目
#[Fillable([
    'name',
    'type',
    'description',
    'price',
    'duration_minutes',
    'capacity',
    'is_active',
])]
class Menu extends Model
{
    public const TYPE_HOTEL = 'hotel';

    public const TYPE_TRIMMING = 'trimming';

    public const TYPE_SHAMPOO = 'shampoo';

    public const TYPES = [
        self::TYPE_HOTEL => 'ペットホテル',
        self::TYPE_TRIMMING => 'トリミング',
        self::TYPE_SHAMPOO => 'シャンプー',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'duration_minutes' => 'integer',
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function priceLabel(): string
    {
        return number_format($this->price).'円'.($this->type === self::TYPE_HOTEL ? '／泊' : '');
    }

    public function durationLabel(): ?string
    {
        return $this->type !== self::TYPE_HOTEL && $this->duration_minutes > 0
            ? $this->duration_minutes.'分' : null;
    }

    // このメニューの予約一覧を取得
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
