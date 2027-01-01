<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class DemoSeed
{
    public function assertDestination(): void
    {
        $expectedDb = realpath(database_path('demo.sqlite'));
        $expectedRoot = realpath(storage_path('app/demo'));
        $disk = config('filesystems.disks.local');
        $actualRoot = realpath($disk['root'] ?? '');
        $connection = DB::connection();

        if (! app()->environment('demo') || $connection->getDriverName() !== 'sqlite'
            || ! $expectedDb || $expectedDb !== realpath(database_path()).DIRECTORY_SEPARATOR.'demo.sqlite'
            || ! $expectedRoot || $expectedRoot !== realpath(storage_path('app')).DIRECTORY_SEPARATOR.'demo' || ! $actualRoot || ($disk['driver'] ?? null) !== 'local'
            || ($actualRoot !== $expectedRoot && ! str_starts_with($actualRoot, $expectedRoot.DIRECTORY_SEPARATOR))) {
            throw new InvalidArgumentException('デモ専用DBまたは画像保存先の設定が異なります。');
        }

        $diskRoot = realpath(Storage::disk('local')->path(''));
        if (! $diskRoot || ($diskRoot !== $expectedRoot && ! str_starts_with($diskRoot, $expectedRoot.DIRECTORY_SEPARATOR))) {
            throw new InvalidArgumentException('デモ専用DBまたは画像保存先の設定が異なります。');
        }

        $databases = $connection->select('PRAGMA database_list');
        $main = collect($databases)->first(fn ($database) => $database->name === 'main');
        if (! $main || realpath($main->file) !== $expectedDb) {
            throw new InvalidArgumentException('デモ専用DBまたは画像保存先の設定が異なります。');
        }
    }

    public function assertEmpty(): void
    {
        foreach (['users', 'pets', 'menus', 'reservations', 'reservation_status_histories', 'care_records'] as $table) {
            if (DB::table($table)->exists()) {
                throw new InvalidArgumentException('このコマンドは初回登録専用です。対象テーブルに既存データがあります。');
            }
        }
    }

    public function save(array $plan, string $adminHash, string $ownerHash): array
    {
        $this->assertDestination();

        return DB::transaction(function () use ($plan, $adminHash, $ownerHash) {
            // SQLiteの書き込み権を確保してから空であることを再確認する。
            DB::statement('UPDATE users SET id = id WHERE 0 = 1');
            $this->assertEmpty();

            $users = $pets = $menus = $reservations = $ids = [];
            foreach ($plan['users'] as $key => $data) {
                $user = new User([
                    'name' => $data['name'],
                    'email' => $key.'@example.com',
                    'password' => $data['role'] === 'admin' ? $adminHash : $ownerHash,
                ]);
                $user->role = $data['role'];
                $user->saveOrFail();
                $users[$key] = $user;
                $ids['users'][$key] = $user->id;
            }
            foreach ($plan['pets'] as $key => $data) {
                $pet = $users[$data['owner']]->pets()->create([
                    'name' => $data['name'],
                    'vaccine_expires_at' => $data['vaccine_expires_at'],
                ]);
                $pets[$key] = $pet;
                $ids['pets'][$key] = $pet->id;
            }
            foreach ($plan['menus'] as $key => $data) {
                $menu = Menu::create($data + ['is_active' => true]);
                $menus[$key] = $menu;
                $ids['menus'][$key] = $menu->id;
            }
            foreach ($plan['reservations'] as $key => $data) {
                $reservation = $pets[$data['pet']]->reservations()->create([
                    'menu_id' => $menus[$data['menu']]->id,
                    'start_at' => $data['start_at']->utc(),
                    'end_at' => $data['end_at']->utc(),
                    'pickup_at' => $data['pickup_at']?->utc(),
                    'status' => $data['status'],
                ]);
                $reservations[$key] = $reservation;
                $ids['reservations'][$key] = $reservation->id;
            }
            foreach ($plan['histories'] as $key => $data) {
                $history = $reservations[$data['reservation']]->statusHistories()->create([
                    'changed_by_user_id' => $users[$data['actor']]->id,
                    'from_status' => $data['from_status'],
                    'to_status' => $data['to_status'],
                    'changed_at' => $data['changed_at']->utc(),
                ]);
                $ids['histories'][$key] = $history->id;
            }
            foreach ($plan['records'] as $key => $data) {
                $record = $reservations[$data['reservation']]->careRecords()->create([
                    'created_by_user_id' => $users[$data['actor']]->id,
                    'recorded_at' => $data['recorded_at']->utc(),
                    'content' => $data['content'],
                ]);
                $ids['records'][$key] = $record->id;
            }

            return $ids;
        });
    }
}
