<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

class DemoPlan
{
    public const TIMEZONE = 'Asia/Tokyo';

    public function build(CarbonImmutable $base): array
    {
        $day = $base->setTimezone(self::TIMEZONE)->startOfDay();
        $at = fn (int $offset, int $hour) => $day->addDays($offset)->setTime($hour, 0);

        $users = [
            'admin' => ['role' => 'admin', 'name' => 'デモ受付担当'],
            'owner-a' => ['role' => 'customer', 'name' => 'デモ飼い主Ａ'],
            'owner-b' => ['role' => 'customer', 'name' => 'デモ飼い主Ｂ'],
        ];

        $warningDays = config('pets.vaccine_expiry_warning_days');
        $pets = [
            'pet-a1' => $this->pet('owner-a', 'デモ・ソラ', $day->addDays($warningDays + 60), '正常'),
            'pet-a2' => $this->pet('owner-a', 'デモ・モモ', $day->addDay(), '期限間近'),
            'pet-b1' => $this->pet('owner-b', 'デモ・ムギ', $day->subDay(), '期限切れ'),
            'pet-b2' => $this->pet('owner-b', 'デモ・ユキ', null, '未登録'),
        ];

        $menus = [
            'hotel' => ['type' => Menu::TYPE_HOTEL, 'name' => 'デモ：ペットホテル1泊', 'price' => 5500, 'duration_minutes' => null, 'capacity' => ReserveSlot::HOTEL_CAPACITY],
            'cut' => ['type' => Menu::TYPE_TRIMMING, 'name' => 'デモ：シャンプー＆カット', 'price' => 6600, 'duration_minutes' => 120, 'capacity' => 1],
            'wash' => ['type' => Menu::TYPE_SHAMPOO, 'name' => 'デモ：シャンプー', 'price' => 3300, 'duration_minutes' => 60, 'capacity' => 1],
        ];

        $reservations = [
            'stay' => $this->reservation('pet-a1', 'hotel', $at(1, 10), $at(2, 11), Reservation::STATUS_CONFIRMED),
            'stay-cut' => $this->reservation('pet-a1', 'cut', $at(1, 13), $at(1, 15), Reservation::STATUS_CONFIRMED),
            'visit' => $this->reservation('pet-a2', 'wash', $at(0, 10), $at(0, 11), Reservation::STATUS_ARRIVED),
            'past-cut' => $this->reservation('pet-b1', 'cut', $at(-3, 13), $at(-3, 15), Reservation::STATUS_COMPLETED),
            'past-cancel' => $this->reservation('pet-b2', 'wash', $at(-2, 11), $at(-2, 12), Reservation::STATUS_CANCELLED),
        ];

        $histories = [
            'visit-arrival' => $this->history('visit', 'admin', 'confirmed', 'arrived', $at(0, 10)),
            'past-arrival' => $this->history('past-cut', 'admin', 'confirmed', 'arrived', $at(-3, 13)),
            'past-finish' => $this->history('past-cut', 'admin', 'arrived', 'completed', $at(-3, 15)),
            'past-cancellation' => $this->history('past-cancel', 'owner-b', 'confirmed', 'cancelled', $at(-4, 12)),
        ];

        $records = [
            'cut-report' => ['reservation' => 'past-cut', 'actor' => 'admin', 'recorded_at' => $at(-3, 15), 'content' => '足まわりを整え、ブラッシングを行いました。'],
        ];

        return compact('users', 'pets', 'menus', 'reservations', 'histories', 'records');
    }

    private function pet(string $owner, string $name, ?CarbonImmutable $expires, string $label): array
    {
        return ['owner' => $owner, 'name' => $name, 'vaccine_expires_at' => $expires?->toDateString(), 'expiry_label' => $label];
    }

    private function reservation(string $pet, string $menu, CarbonImmutable $start, CarbonImmutable $end, string $status): array
    {
        return ['pet' => $pet, 'menu' => $menu, 'start_at' => $start, 'end_at' => $end, 'pickup_at' => $menu === 'hotel' ? $end : null, 'status' => $status];
    }

    private function history(string $reservation, string $actor, string $from, string $to, CarbonImmutable $changedAt): array
    {
        return ['reservation' => $reservation, 'actor' => $actor, 'from_status' => $from, 'to_status' => $to, 'changed_at' => $changedAt];
    }
}
