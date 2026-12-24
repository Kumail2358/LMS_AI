<?php

return [

    // From the Claude Console. Without a key, AI is off and everything else works as before.
    'key' => env('ANTHROPIC_API_KEY'),

    'model' => env('AI_MODEL') ?: 'claude-opus-5-6',

    // What a school may use in a month, in US dollars for each active student. 0.07 is about Rs. 20.
    // `php artisan school:ai-limit` gives one school another limit.
    'monthly_usd_per_student' => (float) (env('AI_MONTHLY_USD_PER_STUDENT') ?? 0.07),

    // US dollars for a million tokens read and a million written. A model that is not here is counted at
    // the highest price, so check https://platform.claude.com/docs/en/about-claude/pricing when changing AI_MODEL.
    'prices' => [
        'claude-opus-5-6'   => ['input' => 4.00, 'output' => 20.00],
        'claude-sonnet-5-6' => ['input' => 2.00, 'output' => 10.00],
        'claude-haiku-5-5'  => ['input' => 0.10, 'output' => 0.50],
        'claude-opus-4-8'   => ['input' => 5.00, 'output' => 25.00],
    ],

];
