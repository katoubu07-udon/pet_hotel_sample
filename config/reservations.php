<?php

return [
    // 定休日なし。日本時間で、毎日同じ受付時間を使う（午前0時からの分数）。
    'hours' => [
        'trimming' => ['open' => 9 * 60, 'close' => 20 * 60],
        'hotel' => ['open' => 8 * 60, 'close' => 21 * 60],
    ],
];
