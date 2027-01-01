<?php

namespace App\Http\Requests;

use App\Models\Menu;
use App\Support\PrivateImage;
use App\Support\ReservationHours;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConfirmReservationRequest extends FormRequest
{
    public const TIMEZONE = 'Asia/Tokyo';

    public const INPUT_FORMAT = 'Y-m-d\TH:i';

    public const NOTE_MAX_LENGTH = 2000;

    protected $redirectRoute = 'reservations.create';

    private ?Menu $menu = null;

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');
        if (is_string($note)) {
            // フォーム送信時の CRLF も改行1文字として扱う。
            $this->merge(['note' => str_replace(["\r\n", "\r"], "\n", $note)]);
        }

        foreach (['start_at', 'pickup_at'] as $field) {
            if (! $this->has($field.'_parts')) {
                continue;
            }

            $date = $this->input($field.'_parts.date');
            $hour = $this->input($field.'_parts.hour');
            $minute = $this->input($field.'_parts.minute');
            $complete = is_string($date) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date)
                && is_string($hour) && preg_match('/\A[0-9]{2}\z/', $hour)
                && is_string($minute) && preg_match('/\A[0-9]{2}\z/', $minute);

            $this->merge([$field => $complete ? $date.'T'.$hour.':'.$minute : null]);
        }
    }

    public function rules(): array
    {
        $fiveMinuteStep = static function (string $attribute, mixed $value, Closure $fail): void {
            if ((int) substr($value, -2) % ReservationHours::MINUTE_STEP !== 0) {
                $fail('時刻は5分刻みで選んでください。');
            }
        };

        return [
            'pet_id' => [
                'bail', 'required', 'integer',
                Rule::exists('pets', 'id')->where('user_id', $this->user()->getKey())->withoutTrashed(),
            ],
            'menu_id' => [
                'bail', 'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $this->menu = Menu::query()->where('is_active', true)->find($value);

                    if ($this->menu === null) {
                        $fail('現在選べるメニューを選択してください。');
                    } elseif ($this->menu->type !== Menu::TYPE_HOTEL && ($this->menu->duration_minutes ?? 0) <= 0) {
                        $fail('所要時間が設定されていません。別のメニューを選択してください。');
                    }
                },
            ],
            'start_at' => [
                'bail', 'required', 'date_format:'.self::INPUT_FORMAT, $fiveMinuteStep,
                function (string $attribute, mixed $value, Closure $fail): void {
                    $start = self::parseDateTime($value);

                    if ($start->lessThanOrEqualTo(now(self::TIMEZONE))) {
                        $fail('予約日時は現在より後の日時を選んでください。');
                    }
                },
            ],
            'pickup_at' => ['bail', 'nullable', 'date_format:'.self::INPUT_FORMAT, $fiveMinuteStep],
            'note' => ['nullable', 'string'],
            'reservation_draft' => ['required_with:cut_image,cut_image_token,remove_cut_image', 'nullable', 'uuid'],
            'cut_image_token' => ['nullable', 'uuid'],
            'remove_cut_image' => $this->routeIs('reservations.confirm') ? ['nullable', 'boolean'] : ['prohibited'],
            'cut_image' => $this->routeIs('reservations.confirm')
                ? ['bail', ...PrivateImage::rules(), function (string $attribute, mixed $value, Closure $fail): void {
                    $contents = file_get_contents($value->getPathname());
                    if ($contents === false || @imagecreatefromstring($contents) === false) {
                        $fail('画像を読み込めませんでした。別の画像を選んでください。');
                    }
                }]
                : ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [$this->validateBookingHours(...), function (Validator $validator): void {
            // 空白だけの入力にも文字数の上限を適用する。
            $note = $this->input('note');
            if (is_string($note) && mb_strlen($note) > self::NOTE_MAX_LENGTH) {
                $validator->errors()->add('note', 'ご希望・備考は'.self::NOTE_MAX_LENGTH.'文字以内で入力してください。');
            }
        }, function (Validator $validator): void {
            if ($this->menu?->type === Menu::TYPE_HOTEL
                && ($this->filled('cut_image_token') || $this->hasFile('cut_image'))) {
                $validator->errors()->add('cut_image', 'ホテルの予約には参考画像を添付できません。');
            }
        }];
    }

    private function validateBookingHours(Validator $validator): void
    {
        $errors = $validator->errors();
        if ($this->menu === null || $errors->has('menu_id')) {
            return;
        }

        $isHotel = $this->menu->type === Menu::TYPE_HOTEL;
        $period = ReservationHours::period($isHotel ? 'hotel' : 'trimming');
        $open = ReservationHours::label($period['open']);
        $close = ReservationHours::label($period['close']);
        $start = $errors->has('start_at') ? null : self::parseDateTime($this->input('start_at'));
        if ($start !== null && ! ReservationHours::contains(ReservationHours::startBounds($this->menu), $start)) {
            $errors->add('start_at', $isHotel
                ? "お預け入れは{$open}から{$close}までの時刻を選んでください。"
                : "トリミングは{$open}以降に開始し、同日の{$close}までに終了する時刻を選んでください。");
        }

        if (! $isHotel || $errors->has('pickup_at')) {
            return;
        }

        if (! $this->filled('pickup_at')) {
            $errors->add('pickup_at', 'お迎え予定日時を入力してください。');

            return;
        }

        $pickup = self::parseDateTime($this->input('pickup_at'));
        if (! ReservationHours::contains(ReservationHours::hotelBounds(), $pickup)) {
            $errors->add('pickup_at', "お迎えは{$open}から{$close}までの時刻を選んでください。");
        } elseif ($start !== null && $pickup->lessThan($start->copy()->startOfDay()->addDay())) {
            $errors->add('pickup_at', 'お迎え予定日時は預け入れ日の翌日以降を指定してください。');
        }
    }

    public function selectedMenu(): Menu
    {
        return $this->menu;
    }

    /** @return array{Carbon, Carbon} */
    public function timeRange(): array
    {
        $data = $this->validated();
        $startAt = self::parseDateTime($data['start_at']);
        $endAt = $this->selectedMenu()->type === Menu::TYPE_HOTEL
            ? self::parseDateTime($data['pickup_at'])
            : $startAt->copy()->addMinutes($this->selectedMenu()->duration_minutes);

        return [$startAt, $endAt];
    }

    public static function parseDateTime(string $value): Carbon
    {
        return Carbon::createFromFormat('!'.self::INPUT_FORMAT, $value, self::TIMEZONE);
    }

    public function messages(): array
    {
        return [
            'pet_id.required' => 'ペットを選択してください。',
            'pet_id.integer' => '登録済みのペットを選択してください。',
            'pet_id.exists' => '登録済みのペットを選択してください。',
            'menu_id.required' => 'メニューを選択してください。',
            'menu_id.integer' => '現在選べるメニューを選択してください。',
            'start_at.required' => '希望開始日時を入力してください。',
            'start_at.date_format' => '希望開始日時を正しい形式で入力してください。',
            'pickup_at.date_format' => 'お迎え予定日時を正しい形式で入力してください。',
            'note.string' => 'ご希望・備考は文字列で入力してください。',
            'reservation_draft.required_with' => '予約入力画面から画像を選び直してください。',
            'reservation_draft.uuid' => '予約入力画面からやり直してください。',
            'cut_image_token.uuid' => '添付画像を利用できません。画像を選び直してください。',
            'cut_image.uploaded' => 'アップロードできませんでした。2MB以内の画像を選んでください。',
            'cut_image.file' => '画像ファイルを選んでください。',
            'cut_image.image' => '画像はJPEG、PNG、WebP形式を選んでください。',
            'cut_image.mimes' => '画像はJPEG、PNG、WebP形式を選んでください。',
            'cut_image.max' => '画像は2MB以内にしてください。',
            'cut_image.dimensions' => '画像は縦横それぞれ4096ピクセル以内にしてください。',
            'cut_image.prohibited' => '予約入力画面で画像を添付してください。',
            'remove_cut_image.boolean' => '画像を外すかどうかを選び直してください。',
            'remove_cut_image.prohibited' => '予約入力画面で画像を外してください。',
        ];
    }
}
