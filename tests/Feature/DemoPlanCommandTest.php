<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoPlanCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections' => [], 'database.default' => 'unavailable']);
        Storage::shouldReceive('disk')->never();
    }

    #[DataProvider('dates')]
    public function test_preview_tracks_the_base_date_without_a_database(string $date, string $next, string $past): void
    {
        $this->assertSame(0, Artisan::call('app:demo-plan', ['--date' => $date]));
        $output = Artisan::output();
        foreach ([
            '予約 stay-cut', "$next 13:00 JST / $next 04:00 UTC",
            '予約 visit', "$date 10:00 JST / $date 01:00 UTC",
            '施術記録 cut-report　予約 past-cut', "$past 15:00 JST / $past 06:00 UTC",
            '正常', '期限間近', '期限切れ', '未登録', 'デモ上の状態',
        ] as $expected) {
            $this->assertStringContainsString($expected, $output);
        }
    }

    public static function dates(): array
    {
        return [
            ['2027-04-30', '2027-05-01', '2027-04-27'],
            ['2028-02-29', '2028-03-01', '2028-02-26'],
        ];
    }

    public function test_omitted_date_uses_today_in_japan_at_the_utc_day_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-04-29 15:01 UTC'), function () {
            $this->assertSame(0, Artisan::call('app:demo-plan'));
            $this->assertStringContainsString('基準日（日本時間） 2027-04-30', Artisan::output());
        });
    }

    public function test_invalid_dates_fail_with_a_japanese_error(): void
    {
        foreach (['2027-02-29', '2027-04-31', '2027-4-1', 'tomorrow', ''] as $date) {
            $this->assertSame(1, Artisan::call('app:demo-plan', ['--date' => $date]));
            $this->assertStringContainsString('基準日は実在する日付を', Artisan::output());
            $this->assertStringNotContainsString('施術記録', Artisan::output());
        }
    }
}
