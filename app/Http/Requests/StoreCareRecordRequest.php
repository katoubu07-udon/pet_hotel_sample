<?php

namespace App\Http\Requests;

use App\Support\AdminReservationFilters;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreCareRecordRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reservation_id' => ['bail', 'required', 'integer'],
            'recorded_at' => [
                'bail', 'required', 'date_format:'.ConfirmReservationRequest::INPUT_FORMAT,
                function (string $attribute, string $value, Closure $fail): void {
                    if (ConfirmReservationRequest::parseDateTime($value)->isFuture()) {
                        $fail('対応日時は現在以前の日時を入力してください。');
                    }
                },
            ],
            'content' => ['bail', 'required', 'string', 'max:5000', 'regex:/(*UCP)\S/u'],
        ];
    }

    public function messages(): array
    {
        return [
            'reservation_id.*' => '対象の予約を選択してください。',
            'recorded_at.required' => '対応日時を入力してください。',
            'recorded_at.date_format' => '対応日時を正しい形式で入力してください。',
            'content.required' => '記録本文を入力してください。',
            'content.string' => '記録本文は文字列で入力してください。',
            'content.max' => '記録本文は5000文字以内で入力してください。',
            'content.regex' => '記録本文を入力してください。',
        ];
    }

    public function getRedirectUrl(): string
    {
        return route('admin.pets.record', ['pet' => $this->route('pet')] + AdminReservationFilters::returnQuery($this));
    }
}
