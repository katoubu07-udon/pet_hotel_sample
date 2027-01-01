<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Pet;
use App\Models\Reservation;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ReserveSlot
{
    public const HOTEL_CAPACITY = 2;

    public function availableHotelRooms(string $start, string $end): int
    {
        $reservations = Reservation::query()
            ->overlapping($start, $end)
            ->notCancelled()
            ->forHotel()
            ->get(['start_at', 'end_at']);

        return max(0, self::HOTEL_CAPACITY - $this->peakOccupancy($reservations, $start, $end));
    }

    // 呼び出し側で SQLite の書き込み権を取得してから実行する。
    public function save(Pet $pet, Menu $menu, Carbon $startAt, Carbon $endAt, ?string $note = null, ?string $cutImagePath = null): void
    {
        $isHotel = $menu->type === Menu::TYPE_HOTEL;
        $start = $startAt->copy()->utc()->toDateTimeString();
        $end = $endAt->copy()->utc()->toDateTimeString();
        $overlaps = Reservation::query()
            ->with('menu:id,type')
            ->overlapping($start, $end)
            ->notCancelled()
            ->where(function ($query) use ($pet, $menu, $isHotel) {
                $query->where('pet_id', $pet->id);
                if ($isHotel) {
                    $query->orWhere(fn ($query) => $query->forHotel());
                } else {
                    $query->orWhere('menu_id', $menu->id);
                }
            })
            ->get();

        $capacityReservations = [];
        foreach ($overlaps as $existing) {
            $existingIsHotel = $existing->menu->type === Menu::TYPE_HOTEL;

            if ($existing->pet_id === $pet->id) {
                if ($isHotel === $existingIsHotel) {
                    $this->reject('このペットには同じ時間帯に同種の予約があります。');
                }

                $existingStart = $existing->start_at->utc()->toDateTimeString();
                $existingEnd = $existing->end_at->utc()->toDateTimeString();
                $contained = $isHotel
                    ? $start <= $existingStart && $existingEnd <= $end
                    : $existingStart <= $start && $end <= $existingEnd;
                if (! $contained) {
                    $this->reject('トリミングの時間全体が宿泊期間に含まれるようにしてください。');
                }
            }

            if ($isHotel ? $existingIsHotel : $existing->menu_id === $menu->id) {
                $capacityReservations[] = $existing;
            }
        }

        $capacity = $isHotel ? self::HOTEL_CAPACITY : $menu->capacity;
        if ($this->peakOccupancy($capacityReservations, $start, $end) >= $capacity) {
            $this->reject($isHotel ? '希望の時間帯は満室です。' : '希望の時間帯は満席です。');
        }

        $pet->reservations()->create([
            'menu_id' => $menu->id,
            'start_at' => $start,
            'end_at' => $end,
            'pickup_at' => $isHotel ? $end : null,
            'status' => Reservation::STATUS_CONFIRMED,
            'note' => filled($note) ? $note : null,
            'cut_image_path' => $cutImagePath,
        ]);
    }

    /** @param iterable<Reservation> $reservations */
    private function peakOccupancy(iterable $reservations, string $start, string $end): int
    {
        $events = [];
        foreach ($reservations as $reservation) {
            $from = max($start, $reservation->start_at->utc()->toDateTimeString());
            $to = min($end, $reservation->end_at->utc()->toDateTimeString());
            $events[$from] = ($events[$from] ?? 0) + 1;
            $events[$to] = ($events[$to] ?? 0) - 1;
        }

        // 同時刻の終了と開始は差し引き、同時に利用する予約数を求める。
        ksort($events);
        $occupied = 0;
        $peak = 0;
        foreach ($events as $change) {
            $occupied += $change;
            $peak = max($peak, $occupied);
        }

        return $peak;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['start_at' => $message])
            ->redirectTo(route('reservations.create'));
    }
}
