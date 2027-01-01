<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

class DemoMenuSeeder extends Seeder
{
    public function run(): void
    {
        Menu::firstOrCreate(
            ['type' => 'hotel', 'name' => 'デモ：ペットホテル1泊'],
            ['price' => 5500, 'duration_minutes' => null, 'capacity' => 2, 'is_active' => true],
        );

        Menu::firstOrCreate(
            ['type' => 'trimming', 'name' => 'デモ：シャンプー＆カット'],
            ['price' => 6600, 'duration_minutes' => 120, 'capacity' => 1, 'is_active' => true],
        );
    }
}
