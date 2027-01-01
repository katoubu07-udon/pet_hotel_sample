<?php

namespace App\Http\Requests;

use App\Models\Menu;
use Illuminate\Validation\Validator;

class UpdateMenuRequest extends StoreMenuRequest
{
    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $menu = $this->route('menu');

            if ($menu instanceof Menu
                && $menu->reservations()->exists()
                && $this->input('type') !== $menu->type) {
                $validator->errors()->add('type', '予約で使用済みのメニューは種類を変更できません。');
            }
        });
    }
}
