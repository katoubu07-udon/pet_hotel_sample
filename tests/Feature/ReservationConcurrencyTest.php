<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReservationConcurrencyTest extends TestCase
{
    public function test_concurrent_requests_cannot_both_take_the_last_slot(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pet-booking-');
        config(['database.connections.sqlite.database' => $file, 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $workers = [];

        try {
            $this->artisan('migrate')->assertSuccessful();
            $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
            $first = User::factory()->create();
            $second = User::factory()->create();
            $firstPet = $first->pets()->create(['name' => 'ポチ']);
            $secondPet = $second->pets()->create(['name' => 'タマ']);
            $menu = Menu::create(['name' => 'カット', 'type' => 'trimming', 'price' => 6000, 'capacity' => 1, 'duration_minutes' => 120]);

            $workerCode = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $kernel->bootstrap();
            Illuminate\Support\Carbon::setTestNow('2027-01-11 03:00:00 UTC');
            $db = Illuminate\Support\Facades\DB::connection();
            $db->statement('PRAGMA busy_timeout = '.(int) $argv[4]);
            $db->beforeExecuting(function ($sql) {
                if (str_starts_with($sql, 'UPDATE reservations')) {
                    echo "attempting\n";
                    flush();
                }
            });
            $request = Illuminate\Http\Request::create('/reservations', 'POST', [
                'pet_id' => $argv[2], 'menu_id' => $argv[3], 'start_at' => '2027-01-11T15:00',
            ]);
            $app->instance('request', $request);
            auth()->setUser(App\Models\User::findOrFail($argv[1]));
            $response = $kernel->handle($request);
            $errors = $request->session()->get('errors');
            echo json_encode([
                $response->getStatusCode(),
                is_array($errors) ? ($errors['default']['messages']['start_at'][0] ?? null) : $errors?->first('start_at'),
                $request->session()->get('success'),
            ], JSON_UNESCAPED_UNICODE);
            PHP;

            foreach ([100, 5000] as $timeout) {
                $workers[] = new Process(
                    [PHP_BINARY, '-r', $workerCode, (string) $second->id, (string) $secondPet->id, (string) $menu->id, (string) $timeout],
                    base_path(),
                    ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'DB_URL' => '', 'SESSION_DRIVER' => 'array'],
                    timeout: 15,
                );
            }
            [$blocked, $waiting] = $workers;

            // 保留中の確定を先にコミットさせる場合と、競合がタイムアウトする場合を比べる。
            Reservation::creating(function () use ($blocked, $waiting): void {
                $blocked->mustRun();
                $this->assertStringContainsString('[302,"ほかの予約処理と競合しました。予約内容と空き状況をもう一度確認してください。",null]', $blocked->getOutput());
                $waiting->start();
                $this->assertTrue($waiting->waitUntil(
                    fn ($type, $output) => $type === Process::OUT && str_contains($output, 'attempting'),
                ));
            });

            $this->actingAs($first)->post(route('reservations.store'), [
                'pet_id' => $firstPet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T15:00',
            ])->assertRedirect(route('reservations.create'))->assertSessionHas('success');

            $this->assertSame(0, $waiting->wait(), $waiting->getErrorOutput());
            $this->assertStringContainsString('[302,"希望の時間帯は満席です。",null]', $waiting->getOutput());
            $this->assertDatabaseCount('reservations', 1);
            $this->assertDatabaseHas('reservations', ['pet_id' => $firstPet->id]);
        } finally {
            Reservation::flushEventListeners();
            foreach ($workers as $worker) {
                $worker->stop();
            }
            DB::purge('sqlite');
            unlink($file);
        }
    }
}
