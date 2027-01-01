<?php

namespace App\Http\Requests;

use App\Models\Menu;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMenuRequest extends FormRequest
{
    public function rules(): array
    {
        $isHotel = $this->input('type') === Menu::TYPE_HOTEL;

        return [
            'name' => ['bail', 'required', 'string', 'max:100'],
            'type' => ['bail', 'required', 'string', Rule::in(array_keys(Menu::TYPES))],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['bail', 'required', 'integer', 'min:0', 'max:4294967295'],
            'duration_minutes' => [$isHotel ? 'exclude' : 'bail', 'required', 'integer', 'min:1', 'max:4294967295'],
            'capacity' => [$isHotel ? 'exclude' : 'bail', 'required', 'integer', 'min:1', 'max:4294967295'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'メニュー名を入力してください。',
            'name.string' => 'メニュー名は文字列で入力してください。',
            'name.max' => 'メニュー名は100文字以内で入力してください。',
            'type.required' => 'メニューの種類を選択してください。',
            'type.string' => '有効なメニューの種類を選択してください。',
            'type.in' => '有効なメニューの種類を選択してください。',
            'description.string' => '説明は文字列で入力してください。',
            'description.max' => '説明は2000文字以内で入力してください。',
            'price.required' => '料金を入力してください。',
            'price.integer' => '料金は0以上の整数で入力してください。',
            'price.min' => '料金は0以上で入力してください。',
            'duration_minutes.required' => '所要時間を入力してください。',
            'duration_minutes.integer' => '所要時間は1以上の整数で入力してください。',
            'duration_minutes.min' => '所要時間は1分以上で入力してください。',
            'capacity.required' => '定員を入力してください。',
            'capacity.integer' => '定員は1以上の整数で入力してください。',
            'capacity.min' => '定員は1以上で入力してください。',
            'is_active.required' => '掲載状態を選択してください。',
            'is_active.boolean' => '掲載状態を選択してください。',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'メニュー名',
            'type' => '種類',
            'description' => '説明',
            'price' => '料金',
            'duration_minutes' => '所要時間',
            'capacity' => '定員',
            'is_active' => '掲載状態',
        ];
    }
}
