<?php

namespace Tests\Feature;

use App\Models\CareRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoSeedCommandTest extends TestCase
{
    private string $temporary;

    private string $oldDatabasePath;

    private string $oldStoragePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->oldDatabasePath = app()->databasePath();
        $this->oldStoragePath = app()->storagePath();
        $this->temporary = sys_get_temp_dir().'/demo-seed-'.bin2hex(random_bytes(8));
        mkdir($this->temporary.'/database', 0700, true);
        mkdir($this->temporary.'/storage/app/demo', 0700, true);
        touch($this->temporary.'/database/demo.sqlite');
        app()->useDatabasePath($this->temporary.'/database');
        app()->useStoragePath($this->temporary.'/storage');
        app()['env'] = 'demo';
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->temporary.'/database/demo.sqlite',
            'database.connections.sqlite.url' => null,
            'filesystems.disks.local.root' => $this->temporary.'/storage/app/demo',
        ]);
        DB::purge();
        Artisan::call('migrate', ['--path' => $this->oldDatabasePath.'/migrations', '--realpath' => true, '--force' => true]);
    }

    protected function tearDown(): void
    {
        CareRecord::flushEventListeners();
        DB::disconnect();
        app()->useDatabasePath($this->oldDatabasePath);
        app()->useStoragePath($this->oldStoragePath);
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    private function runDemoSeed(): void
    {
        $this->artisan('app:demo-seed', ['--date' => '2027-04-30'])
            ->expectsConfirmation('この計画をデモ環境に登録しますか？', 'yes')
            ->expectsQuestion('管理者用パスワード', 'admin-pass-test')
            ->expectsQuestion('管理者用パスワード確認', 'admin-pass-test')
            ->expectsQuestion('飼い主用パスワード', 'owner-pass-test')
            ->expectsQuestion('飼い主用パスワード確認', 'owner-pass-test')
            ->assertSuccessful();
    }

    public function test_registers_complete_plan_with_hashes_and_utc_relations(): void
    {
        $this->runDemoSeed();
        foreach (['users' => 3, 'pets' => 4, 'menus' => 3, 'reservations' => 5, 'reservation_status_histories' => 4, 'care_records' => 1] as $table => $count) {
            $this->assertSame($count, DB::table($table)->count());
        }
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->assertTrue(Hash::check('admin-pass-test', $admin->password));
        $this->assertTrue(Hash::check('owner-pass-test', User::where('role', 'customer')->firstOrFail()->password));
        $this->assertSame(3, User::where('email', 'like', '%@example.com')->count());
        $record = DB::table('care_records')->first();
        $reservation = DB::table('reservations')->where('id', $record->reservation_id)->first();
        $this->assertSame('completed', $reservation->status);
        $this->assertSame('2027-04-27 06:00:00', $record->recorded_at);
        $this->assertSame($admin->id, $record->created_by_user_id);
        $this->assertSame(1, DB::table('reservations')->where('status', 'arrived')->count());
    }

    public function test_reservations_follow_capacity_hours_and_status_history(): void
    {
        $this->runDemoSeed();
        $reservations = DB::table('reservations')->join('menus', 'menus.id', '=', 'reservations.menu_id')
            ->select('reservations.*', 'menus.type', 'menus.capacity', 'menus.duration_minutes')->get();
        foreach ($reservations as $reservation) {
            $start = CarbonImmutable::parse($reservation->start_at, 'UTC')->setTimezone('Asia/Tokyo');
            $end = CarbonImmutable::parse($reservation->end_at, 'UTC')->setTimezone('Asia/Tokyo');
            $this->assertSame(0, $start->minute % 5);
            $this->assertSame(0, $end->minute % 5);
            $this->assertTrue($end->greaterThan($start));
            if ($reservation->type === 'hotel') {
                $this->assertTrue($start->hour >= 8 && $start->hour <= 21);
                $this->assertTrue($end->hour >= 8 && $end->hour <= 21);
                $this->assertTrue($end->startOfDay()->greaterThan($start->startOfDay()));
            } else {
                $this->assertTrue($start->hour >= 9 && $end->hour <= 20);
                $this->assertSame($reservation->duration_minutes, (int) $start->diffInMinutes($end));
            }
            $histories = DB::table('reservation_status_histories')->where('reservation_id', $reservation->id)->orderBy('changed_at')->get();
            $status = 'confirmed';
            foreach ($histories as $history) {
                $this->assertSame($status, $history->from_status);
                $status = $history->to_status;
            }
            $this->assertSame($reservation->status, $status);
        }
        $active = $reservations->where('status', '!=', 'cancelled');
        foreach ($active as $a) {
            $overlaps = $active->filter(fn ($b) => $b->id !== $a->id && $a->start_at < $b->end_at && $a->end_at > $b->start_at);
            $sameRoomType = $overlaps->filter(fn ($b) => $a->type === 'hotel' ? $b->type === 'hotel' : $b->menu_id === $a->menu_id);
            $this->assertLessThan($a->type === 'hotel' ? 2 : $a->capacity, $sameRoomType->count());
            foreach ($overlaps->where('pet_id', $a->pet_id) as $b) {
                $hotel = $a->type === 'hotel' ? $a : $b;
                $other = $a->type === 'hotel' ? $b : $a;
                $this->assertSame('hotel', $hotel->type);
                $this->assertNotSame('hotel', $other->type);
                $this->assertTrue($hotel->start_at <= $other->start_at && $other->end_at <= $hotel->end_at);
            }
        }
    }

    public function test_rejects_wrong_disk_and_database(): void
    {
        config(['filesystems.disks.local.root' => $this->temporary.'/storage']);
        $this->artisan('app:demo-seed')->expectsOutput('デモ専用DBまたは画像保存先の設定が異なります。')->assertFailed();
        config(['filesystems.disks.local.root' => $this->temporary.'/storage/app/demo']);
        touch($this->temporary.'/database/other.sqlite');
        config(['database.connections.sqlite.database' => $this->temporary.'/database/other.sqlite']);
        DB::purge();
        $this->artisan('app:demo-seed')->expectsOutput('デモ専用DBまたは画像保存先の設定が異なります。')->assertFailed();
        DB::purge();
        config(['database.connections.sqlite.database' => $this->temporary.'/database/demo.sqlite']);
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_existing_data_prevents_registration(): void
    {
        DB::table('menus')->insert(['name' => '既存', 'type' => 'hotel', 'price' => 1]);
        $this->artisan('app:demo-seed')->expectsOutput('このコマンドは初回登録専用です。対象テーブルに既存データがあります。')->assertFailed();
        $this->assertSame(1, DB::table('menus')->count());
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_failure_rolls_back_every_table(): void
    {
        CareRecord::creating(fn () => throw new \RuntimeException('simulated'));
        $this->artisan('app:demo-seed', ['--date' => '2027-04-30'])
            ->expectsConfirmation('この計画をデモ環境に登録しますか？', 'yes')
            ->expectsQuestion('管理者用パスワード', 'admin-pass-test')
            ->expectsQuestion('管理者用パスワード確認', 'admin-pass-test')
            ->expectsQuestion('飼い主用パスワード', 'owner-pass-test')
            ->expectsQuestion('飼い主用パスワード確認', 'owner-pass-test')
            ->expectsOutput('登録に失敗しました。変更は取り消されました。')
            ->assertFailed();
        foreach (['users', 'pets', 'menus', 'reservations', 'reservation_status_histories', 'care_records'] as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
    }

    public function test_non_interactive_execution_is_rejected(): void
    {
        $this->assertSame(1, Artisan::call('app:demo-seed', ['--no-interaction' => true]));
        $this->assertSame(0, DB::table('users')->count());
    }
}
