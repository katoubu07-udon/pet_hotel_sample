<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ReservationDraft
{
    public function id(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    public function read(int $userId, string $draft): array
    {
        return Cache::get($this->key($userId, $draft), ['input' => [], 'errors' => []]);
    }

    public function remember(Request $request, string $draft, ?string $token, array $errors = []): void
    {
        $input = $request->only(['pet_id', 'menu_id', 'start_at', 'start_at_parts', 'pickup_at', 'pickup_at_parts', 'note']);
        $input['cut_image_token'] = $token;

        Cache::put($this->key($request->user()->id, $draft), compact('input', 'errors'), now()->addHours(ReservationCutImage::LIFETIME_HOURS));
    }

    public function forget(int $userId, string $draft): void
    {
        Cache::forget($this->key($userId, $draft));
    }

    private function key(int $userId, string $draft): string
    {
        return 'reservation-draft:'.$userId.':'.$draft;
    }
}
