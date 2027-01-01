<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as Validation;

class AdminReservationFilters
{
    public static function validator(mixed $day, mixed $date): Validation
    {
        return Validator::make(compact('day', 'date'), [
            'day' => ['required', 'in:today,tomorrow,custom'],
            'date' => ['exclude_unless:day,custom', 'bail', 'required', 'date_format:Y-m-d', 'date'],
        ], [
            'day.required' => '表示する日を選択してください。',
            'day.in' => '本日、明日、指定日から選択してください。',
            'date.required' => '日付を指定してください。',
            'date.date_format' => '有効な日付を指定してください。',
            'date.date' => '有効な日付を指定してください。',
        ]);
    }

    public static function returnQuery(Request $request): array
    {
        $filter = self::validator($request->query('day', 'today'), $request->query('date'));
        $filters = $filter->passes() ? $filter->validated() : [];
        $page = filter_var($request->query('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page !== false) {
            $filters['page'] = $page;
        }

        return $filters;
    }
}
