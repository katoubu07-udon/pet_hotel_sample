<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\View\View;

class MenuController extends Controller
{
    public function index(): View
    {
        $typesByCategory = [
            'ペットホテル' => [Menu::TYPE_HOTEL],
            'トリミング' => ['trimming', 'shampoo'],
        ];

        $menus = Menu::query()
            ->where('is_active', true)
            ->whereIn('type', array_merge(...array_values($typesByCategory)))
            ->orderBy('id')
            ->get();

        $categories = collect($typesByCategory)
            ->map(fn (array $types) => $menus->whereIn('type', $types))
            ->filter(fn ($items) => $items->isNotEmpty());

        return view('menus.index', compact('categories'));
    }
}
