<?php

namespace App\Support;

class PrivateImage
{
    public const MAX_KILOBYTES = 2048;

    public const MAX_PIXELS = 4096;

    public static function rules(): array
    {
        return [
            'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KILOBYTES,
            'dimensions:max_width='.self::MAX_PIXELS.',max_height='.self::MAX_PIXELS,
        ];
    }
}
