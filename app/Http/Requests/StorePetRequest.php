<?php

namespace App\Http\Requests;

use App\Models\Pet;
use App\Support\PrivateImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ペットの入力項目だけを検証する
    public function rules(): array
    {
        return [
            'photo' => PrivateImage::rules(),
            'name' => ['required', 'string', 'max:100'],
            'breed' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', Rule::in(array_keys(Pet::GENDERS))],
            'birthday' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'weight' => ['nullable', 'numeric', 'gt:0', 'max:9999.99', 'regex:/\A[0-9]+(?:\.[0-9]{1,2})?\z/'],
            'personality' => ['nullable', 'string', 'max:2000'],
            'food' => ['nullable', 'string', 'max:2000'],
            'allergy' => ['nullable', 'string', 'max:2000'],
            'vaccine_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'vaccine_expires_at' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('vaccine_date'), ['after_or_equal:vaccine_date'])],
        ];
    }

    public function attributes(): array
    {
        return [
            'photo' => '写真', 'name' => '名前', 'breed' => '犬種', 'gender' => '性別', 'birthday' => '誕生日',
            'weight' => '体重', 'personality' => '性格', 'food' => '食事', 'allergy' => 'アレルギー',
            'vaccine_date' => 'ワクチン接種日', 'vaccine_expires_at' => 'ワクチン有効期限',
        ];
    }

    public function messages(): array
    {
        return [
            'photo.uploaded' => '写真をアップロードできませんでした。2MB以内の画像を選んでください。',
            'photo.file' => '写真ファイルを選んでください。',
            'photo.image' => '写真は画像ファイルを選んでください。',
            'photo.mimes' => '写真はJPEG、PNG、WebP形式を選んでください。',
            'photo.max' => '写真は2MB以内にしてください。',
            'photo.dimensions' => '写真は縦横それぞれ4096ピクセル以内にしてください。',
            'required' => ':attributeを入力してください。',
            'string' => ':attributeは文字列で入力してください。',
            'name.max' => '名前は100文字以内で入力してください。',
            'breed.max' => '犬種は100文字以内で入力してください。',
            'personality.max' => '性格は2000文字以内で入力してください。',
            'food.max' => '食事は2000文字以内で入力してください。',
            'allergy.max' => 'アレルギーは2000文字以内で入力してください。',
            'in' => ':attributeを選択肢から選んでください。',
            'date_format' => ':attributeを正しい日付で入力してください。',
            'before_or_equal' => ':attributeは今日以前の日付を入力してください。',
            'after_or_equal' => 'ワクチン有効期限は接種日以降にしてください。',
            'weight.numeric' => '体重は数値で入力してください。',
            'weight.gt' => '体重は0より大きい値を入力してください。',
            'weight.max' => '体重は9999.99kg以下で入力してください。',
            'weight.regex' => '体重は小数点以下2桁までで入力してください。',
        ];
    }
}
