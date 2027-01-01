<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMenuRequest;
use App\Http\Requests\UpdateMenuRequest;
use App\Models\Menu;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminMenuController extends Controller
{
    public function index(): View
    {
        $menus = Menu::query()->withCount('reservations')->orderBy('id')->paginate(15);

        return view('admin.menus.index', compact('menus'));
    }

    public function create(): View
    {
        return view('admin.menus.create', ['types' => Menu::TYPES]);
    }

    public function store(StoreMenuRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'type', 'description', 'price', 'duration_minutes', 'capacity', 'is_active']);

        if ($data['type'] === Menu::TYPE_HOTEL) {
            $data['duration_minutes'] = null;
            $data['capacity'] = 1;
        }

        Menu::query()->create($data);

        return redirect()->route('admin.menus.index')->with('success', 'メニューを登録しました。');
    }

    public function edit(Menu $menu): View
    {
        $menu->loadCount('reservations');

        return view('admin.menus.edit', ['menu' => $menu, 'types' => Menu::TYPES]);
    }

    public function update(UpdateMenuRequest $request, Menu $menu): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'type', 'description', 'price', 'duration_minutes', 'capacity', 'is_active']);

        if ($data['type'] === Menu::TYPE_HOTEL) {
            $data['duration_minutes'] = null;
            $data['capacity'] = 1;
        }

        DB::transaction(function () use ($menu, $data): void {
            $lockedMenu = Menu::query()->whereKey($menu->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedMenu->reservations()->exists() && $data['type'] !== $lockedMenu->type) {
                throw ValidationException::withMessages([
                    'type' => '予約で使用済みのメニューは種類を変更できません。',
                ]);
            }

            $lockedMenu->update($data);
        });

        return redirect()->route('admin.menus.index')->with('success', 'メニューを更新しました。');
    }

    public function end(Menu $menu): RedirectResponse
    {
        $menu->update(['is_active' => false]);

        return redirect()->route('admin.menus.index')->with('success', '「'.$menu->name.'」の掲載を終了しました。新規予約の選択肢には表示されません。');
    }

    public function destroy(Menu $menu): RedirectResponse
    {
        try {
            DB::transaction(function () use ($menu): void {
                $lockedMenu = Menu::query()->whereKey($menu->getKey())->lockForUpdate()->firstOrFail();

                if ($lockedMenu->reservations()->exists()) {
                    throw ValidationException::withMessages([
                        'menu' => '予約履歴があるため削除できません。掲載を終了してください。',
                    ]);
                }

                $lockedMenu->delete();
            });
        } catch (QueryException $exception) {
            $message = strtolower($exception->getMessage());
            $isForeignKeyConflict = str_contains($message, 'foreign key')
                || str_contains($message, 'database is locked')
                || str_contains($message, 'database table is locked');

            if (! $isForeignKeyConflict) {
                throw $exception;
            }

            return redirect()->route('admin.menus.index')->withErrors([
                'menu' => '削除中に予約が登録されたため削除できませんでした。掲載を終了してください。',
            ]);
        }

        return redirect()->route('admin.menus.index')->with('success', 'メニュー「'.$menu->name.'」を削除しました。');
    }
}
