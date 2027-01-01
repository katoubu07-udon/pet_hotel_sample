<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

// ペット情報としてまとめて保存できる項目
#[Fillable([
    'name',
    'breed',
    'gender',
    'birthday',
    'weight',
    'personality',
    'food',
    'allergy',
    'medication_notes',
    'vaccine_date',
    'vaccine_expires_at',
    'photo_path',
])]
class Pet extends Model
{
    // 性別の保存値と表示名
    public const GENDERS = ['male' => 'オス', 'female' => 'メス', 'unknown' => '不明'];

    // 削除日時を記録し、通常の検索から非表示にする
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'weight' => 'decimal:2',
            'vaccine_date' => 'date',
            'vaccine_expires_at' => 'date',
        ];
    }

    // このペットの飼い主を取得
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // このペットの予約一覧を取得
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function careRecords(): HasManyThrough
    {
        return $this->hasManyThrough(CareRecord::class, Reservation::class);
    }
}
