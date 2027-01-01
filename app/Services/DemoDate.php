<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

class DemoDate
{
    public static function parse(mixed $value, bool $provided): CarbonImmutable
    {
        $today = CarbonImmutable::today(DemoPlan::TIMEZONE);
        if (! $provided) {
            return $today;
        }

        if (! is_string($value) || ! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new InvalidArgumentException('基準日は実在する日付を YYYY-MM-DD 形式で指定してください。');
        }

        return $today->setDate((int) $parts[1], (int) $parts[2], (int) $parts[3]);
    }
}
