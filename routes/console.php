<?php

use App\Services\ReservationCutImage;
use App\Services\ReservationWrite;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reservations:prune-cut-images', function (ReservationCutImage $images, ReservationWrite $write): void {
    $this->info($images->prune($write).'件の期限切れ画像を削除しました。');
})->purpose('予約に使われていない期限切れの参考画像を削除する');

Schedule::command('reservations:prune-cut-images')->hourly();
