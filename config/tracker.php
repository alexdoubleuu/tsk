<?php

return [
    'password_hash' => env('TRACKER_PASSWORD_HASH', ''),
    'timezone' => env('TRACKER_TIMEZONE', 'Asia/Singapore'),
    'eod_time' => env('TRACKER_EOD_TIME', '18:00'),
    'deepseek_key' => env('DEEPSEEK_API_KEY', ''),
    'deepseek_model' => env('DEEPSEEK_MODEL', 'deepseek-flash'),
];
