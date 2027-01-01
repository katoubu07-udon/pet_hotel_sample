<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationCutImage
{
    private const DIRECTORY = 'reservation-cut-images';

    public const LIFETIME_HOURS = 24;

    public const UNAVAILABLE = '添付画像を利用できません。画像を選び直してください。';

    public function pendingPath(int $userId, string $draft, string $token): ?string
    {
        if (! Str::isUuid($draft) || ! Str::isUuid($token)) {
            return null;
        }

        $directory = $this->directory($userId, $draft);
        if (Cache::get($directory) !== $token) {
            return null;
        }

        $path = $directory.'/'.$token;
        $disk = Storage::disk('local');
        $timestamp = @filemtime($disk->path($path));

        return $timestamp !== false && ! $this->isExpired($timestamp) && ! $this->isReserved($path)
            ? $path : null;
    }

    // 確定処理と同じ書き込みロック内で、一時画像を差し替える。
    public function replace(int $userId, string $draft, ?UploadedFile $file, ReservationWrite $write): ?string
    {
        $directory = $this->directory($userId, $draft);
        $token = $file ? (string) Str::uuid() : null;
        $obsoleteFiles = [];

        $write->run(function () use ($directory, $draft, $file, $token, &$obsoleteFiles): void {
            $disk = Storage::disk('local');
            $previousFiles = $disk->files($directory);

            if ($file && $disk->putFileAs($directory, $file, $token, 'private') === false) {
                throw ValidationException::withMessages(['cut_image' => '画像を保存できませんでした。もう一度お試しください。'])
                    ->redirectTo(route('reservations.create', ['draft' => $draft]));
            }

            if ($token !== null) {
                Cache::put($directory, $token, now()->addHours(self::LIFETIME_HOURS));
            } else {
                Cache::forget($directory);
            }

            foreach ($previousFiles as $path) {
                if (! $this->isReserved($path)) {
                    $obsoleteFiles[] = $path;
                }
            }
        }, 'cut_image', route('reservations.create', ['draft' => $draft]));

        // 更新が失敗しても、差し替え前の画像で再試行できるようにする。
        foreach ($obsoleteFiles as $path) {
            $this->delete($path);
        }

        return $token;
    }

    public function response(?string $path): Response
    {
        $contents = $path ? Storage::disk('local')->get($path) : null;
        abort_unless(is_string($contents), 404);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function prune(ReservationWrite $write): int
    {
        $removed = 0;
        $disk = Storage::disk('local');
        $emptyDrafts = [];

        foreach ($disk->getDriver()->listContents(self::DIRECTORY, true) as $entry) {
            $path = $entry->path();
            if (! $this->isExpired($entry->lastModified())) {
                continue;
            }
            if ($entry->isDir()) {
                // 手動で添付を外した入力用ディレクトリも、空のままなら削除候補にする。
                if (substr_count($path, '/') === 2 && $disk->files($path) === []) {
                    $emptyDrafts[$path] = true;
                }

                continue;
            }
            if ($this->isReserved($path)) {
                continue;
            }

            $write->run(function () use ($disk, $path, &$removed, &$emptyDrafts): void {
                if (! $this->isReserved($path) && $disk->exists($path) && $this->isExpired($disk->lastModified($path)) && $this->delete($path)) {
                    $removed++;
                    $emptyDrafts[dirname($path)] = true;
                }
            }, 'cut_image', route('reservations.create'));
        }

        // 一覧の走査が終わってから、書き込みロック内で空のディレクトリだけを削除する。
        foreach (array_keys($emptyDrafts) as $directory) {
            $write->run(fn () => @rmdir($disk->path($directory)), 'cut_image', route('reservations.create'));
        }

        return $removed;
    }

    private function directory(int $userId, string $draft): string
    {
        return self::DIRECTORY.'/'.$userId.'/'.$draft;
    }

    private function isReserved(string $path): bool
    {
        return Reservation::query()->where('cut_image_path', $path)->exists();
    }

    private function isExpired(?int $timestamp): bool
    {
        return $timestamp === null || $timestamp <= now()->subHours(self::LIFETIME_HOURS)->timestamp;
    }

    private function delete(string $path): bool
    {
        if (Storage::disk('local')->delete($path)) {
            return true;
        }

        Log::warning('Could not delete an unconfirmed reservation image. Cleanup will retry.', ['path' => $path]);

        return false;
    }
}
