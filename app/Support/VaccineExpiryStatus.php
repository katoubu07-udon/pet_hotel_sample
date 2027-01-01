<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

enum VaccineExpiryStatus
{
    case Unregistered;
    case Expired;
    case DueToday;
    case DueSoon;
    case Current;

    public static function forDate(?CarbonInterface $expiresAt): self
    {
        if ($expiresAt === null) {
            return self::Unregistered;
        }

        // 保存された期限は時刻のない日付として、日本時間の暦日と比較する。
        $expiresOn = $expiresAt->toDateString();
        $today = Carbon::today('Asia/Tokyo');
        $todayDate = $today->toDateString();

        return match (true) {
            $expiresOn < $todayDate => self::Expired,
            $expiresOn === $todayDate => self::DueToday,
            $expiresOn <= $today->addDays(config('pets.vaccine_expiry_warning_days'))->toDateString() => self::DueSoon,
            default => self::Current,
        };
    }
}
