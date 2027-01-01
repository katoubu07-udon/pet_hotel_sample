<?php

namespace App\Support;

use App\Models\Menu;
use Carbon\CarbonInterface;

class ReservationHours
{
    public const MINUTE_STEP = 5;

    /** @return array{open: int, close: int} */
    public static function period(string $service): array
    {
        return config('reservations.hours.'.$service);
    }

    /** @return array{first: int, last: int}|null */
    public static function startBounds(Menu $menu): ?array
    {
        if ($menu->type === Menu::TYPE_HOTEL) {
            return self::hotelBounds();
        }

        $duration = $menu->duration_minutes;
        if ($duration === null || $duration <= 0) {
            return null;
        }

        $period = self::period('trimming');

        return self::bounds($period['open'], $period['close'] - $duration);
    }

    /** @return array{first: int, last: int}|null */
    public static function hotelBounds(): ?array
    {
        $period = self::period('hotel');

        return self::bounds($period['open'], $period['close']);
    }

    public static function contains(?array $bounds, CarbonInterface $time): bool
    {
        $minutes = $time->hour * 60 + $time->minute;

        return $bounds !== null && $minutes >= $bounds['first'] && $minutes <= $bounds['last'];
    }

    public static function label(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return array{first: int, last: int}|null */
    private static function bounds(int $first, int $last): ?array
    {
        if ($last < $first) {
            return null;
        }

        // 受付範囲を外側へ広げずに、5分刻みで選べる両端を求める。
        $first = intdiv($first + self::MINUTE_STEP - 1, self::MINUTE_STEP) * self::MINUTE_STEP;
        $last = intdiv($last, self::MINUTE_STEP) * self::MINUTE_STEP;

        return $first <= $last ? compact('first', 'last') : null;
    }
}
