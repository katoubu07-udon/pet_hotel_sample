<?php

namespace Tests\Feature;

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_see_only_published_menus_grouped_by_category(): void
    {
        Menu::create(['name' => 'カットコース', 'type' => 'trimming', 'price' => 6500, 'duration_minutes' => 90]);
        Menu::create(['name' => '個室ステイ', 'type' => 'hotel', 'price' => 4800, 'description' => '個室でのお預かり', 'duration_minutes' => 30]);
        Menu::create(['name' => 'シャンプーコース', 'type' => 'shampoo', 'price' => 3500, 'duration_minutes' => 0]);
        Menu::create(['name' => '受付停止コース', 'type' => 'hotel', 'price' => 9200, 'is_active' => false]);

        $this->get(route('home'))->assertOk()->assertSee('メニュー・料金')->assertSee('href="'.route('menus.index').'"', false);
        $this->get('/menus')->assertOk()
            ->assertSeeInOrder([
                'ペットホテル</h2>', '個室ステイ', '4,800円／泊', '個室でのお預かり',
                'トリミング</h2>', 'カットコース', '6,500円', '所要時間 90分', 'シャンプーコース', '3,500円',
            ], false)
            ->assertDontSee('受付停止コース')
            ->assertDontSee('9,200円')
            ->assertDontSee('所要時間 30分')
            ->assertDontSee('所要時間 0分')
            ->assertDontSee('掲載中のメニューはありません');
    }

    public function test_empty_message_is_shown_when_no_menu_is_published(): void
    {
        Menu::create(['name' => '非公開コース', 'type' => 'trimming', 'price' => 4500, 'is_active' => false]);

        $this->get(route('menus.index'))->assertOk()
            ->assertSee('掲載中のメニューはありません')
            ->assertDontSee('非公開コース');
    }
}
