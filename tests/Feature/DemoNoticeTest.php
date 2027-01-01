<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoNoticeTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = '就職活動用の公開デモです。実在する施設ではなく、実際の予約はできません。入力には架空の情報を使用し、個人情報や私的な写真は登録しないでください。';

    #[DataProvider('environments')]
    public function test_notice_matches_environment_on_guest_member_and_admin_pages(string $environment, bool $visible): void
    {
        config(['app.env' => $environment]);
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'テスト']);
        $menu = Menu::create(['name' => 'シャンプー', 'type' => 'shampoo', 'price' => 3000, 'duration_minutes' => 60]);
        $admin = User::factory()->create(['role' => 'admin']);

        $responses = [
            $this->get(route('home')),
            $this->actingAs($owner)->get(route('pets.index')),
            $this->post(route('reservations.confirm'), [
                'pet_id' => $pet->id,
                'menu_id' => $menu->id,
                'start_at' => Carbon::tomorrow('Asia/Tokyo')->setTime(10, 0)->format('Y-m-d\TH:i'),
            ]),
            $this->actingAs($admin)->get(route('admin.index')),
        ];

        foreach ($responses as $response) {
            $response->assertOk();
            if ($visible) {
                $response->assertSeeText(self::NOTICE);
            } else {
                $response->assertDontSeeText(self::NOTICE);
            }
        }
        $responses[2]->assertSee('予約を確定する');
    }

    public static function environments(): array
    {
        return [
            'demo' => ['demo', true],
            'local' => ['local', false],
            'testing' => ['testing', false],
        ];
    }
}
