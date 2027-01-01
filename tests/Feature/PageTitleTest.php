<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PageTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_and_layout_have_a_single_title(): void
    {
        $titles = [
            'home' => 'わんこのおうち｜ペットホテル・トリミング',
            'register' => '会員登録｜わんこのおうち',
            'login' => 'ログイン｜わんこのおうち',
            'menus.index' => 'メニュー・料金｜わんこのおうち',
        ];
        foreach ($titles as $name => $expected) {
            $this->assertPageTitle($this->get(route($name))->assertOk()->getContent(), $expected);
        }

        $this->assertPageTitle(view('layouts.app', ['pageTitle' => '   '])->render(), $titles['home']);
    }

    public function test_member_and_admin_pages_have_distinct_titles_and_escape_pet_names(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $petName = 'ポチ &amp; </title>';
        $pet = $admin->pets()->create(['name' => $petName]);
        $menu = Menu::create(['name' => 'カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6000]);
        $this->actingAs($admin);

        foreach ([
            route('pets.index') => '自分のペット',
            route('pets.create') => 'ペット登録',
            route('pets.show', $pet) => $petName.'の詳細',
            route('pets.edit', $pet) => 'ペット情報の編集',
            route('reservations.index') => '自分の予約',
            route('admin.index') => '管理トップ',
            route('admin.reservations.index') => '管理者予約一覧',
            route('admin.pets.record', $pet) => $petName.'のカルテ',
            route('admin.menus.index') => 'メニュー管理',
            route('admin.menus.create') => 'メニューを新規登録',
            route('admin.menus.edit', $menu) => 'メニューを編集',
        ] as $url => $expected) {
            $this->assertPageTitle($this->get($url)->assertOk()->getContent(), $expected.'｜わんこのおうち');
        }
    }

    public function test_booking_titles_distinguish_input_confirmation_and_completion(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11 03:00:00', 'UTC'));
        $owner = User::factory()->create();
        $pet = $owner->pets()->create(['name' => 'ポチ']);
        $menu = Menu::create(['name' => 'カット', 'type' => Menu::TYPE_TRIMMING, 'price' => 6000, 'duration_minutes' => 60]);
        $input = ['pet_id' => $pet->id, 'menu_id' => $menu->id, 'start_at' => '2027-01-11T15:00'];
        $this->actingAs($owner);

        $this->assertPageTitle($this->get(route('reservations.create'))->assertOk()->getContent(), '予約入力｜わんこのおうち');
        $this->assertPageTitle($this->post(route('reservations.confirm'), $input)->assertOk()->getContent(), '予約内容の確認｜わんこのおうち');
        $this->post(route('reservations.store'), $input)->assertRedirect(route('reservations.create'));
        $completion = $this->get(route('reservations.create'))->assertOk()->assertSee('予約が確定しました。');
        $this->assertPageTitle($completion->getContent(), '予約完了｜わんこのおうち');
        $this->assertPageTitle($this->get(route('reservations.create'))->assertOk()->getContent(), '予約入力｜わんこのおうち');
    }

    private function assertPageTitle(string $html, string $expected): void
    {
        preg_match_all('/<title\b[^>]*>(.*?)<\/title>/is', $html, $titles);
        $this->assertSame([e($expected)], $titles[1]);
    }
}
