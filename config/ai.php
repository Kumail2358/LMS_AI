<?php

return [

    // From the Claude Console. Without a key, AI is off and everything else works as before.
    'key' => env('ANTHROPIC_API_KEY'),

    'model' => env('AI_MODEL') ?: 'claude-opus-5-6',

    // What a school may use in a month, in rupees for each active student. Its admin can choose another
    // limit in Settings, up to the maximum. `php artisan school:ai-max` gives one school another maximum.
    'rupees_per_student'     => (float) (env('AI_RUPEES_PER_STUDENT') ?? 20),
    'max_rupees_per_student' => (float) (env('AI_MAX_RUPEES_PER_STUDENT') ?? 50),

    // Claude is paid in dollars. Update this when the exchange rate moves.
    'rupees_per_dollar' => (float) (env('AI_RUPEES_PER_DOLLAR') ?: 276),

    // US dollars for a million tokens read and a million written. A model that is not here is counted at
    // the highest price, so check https://platform.claude.com/docs/en/about-claude/pricing when changing AI_MODEL.
    'prices' => [
        'claude-opus-5-6'   => ['input' => 4.00, 'output' => 20.00],
        'claude-sonnet-5-6' => ['input' => 2.00, 'output' => 10.00],
        'claude-haiku-5-5'  => ['input' => 0.10, 'output' => 0.50],
        'claude-opus-4-8'   => ['input' => 5.00, 'output' => 25.00],
    ],

];
