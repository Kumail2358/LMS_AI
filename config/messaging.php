<?php

return [

    // Ways to reach people outside the app. Each class implements App\Messaging\Channel.
    'channels' => [
        'email'    => App\Messaging\EmailChannel::class,
        'whatsapp' => App\Messaging\WhatsAppChannel::class,
    ],

    // Meta's WhatsApp Cloud API. One number serves every school, so each message names the school.
    'whatsapp' => [
        'url'          => env('WHATSAPP_URL', 'https://graph.facebook.com/v26.0'),
        'token'        => env('WHATSAPP_TOKEN'),
        'phone_id'     => env('WHATSAPP_PHONE_ID'),
        'account_id'   => env('WHATSAPP_ACCOUNT_ID'),
        // For delivery reports, sent by Meta to /api/webhooks/whatsapp.
        'app_secret'   => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'language'     => 'en',

        // Meta must approve each text before it can be used: run "php artisan whatsapp:templates".
        // To change an approved text, give it a new name and run the command again.
        // A text cannot start or end with a {{value}}.
        'templates' => [
            'attendance' => [
                'name' => 'school_attendance_update',
                'text' => 'Assalam-o-Alaikum, this is an attendance update from {{school}}. {{message}} Please contact the school office if this is a mistake.',
            ],
            'exam' => [
                'name' => 'school_exam_update',
                'text' => 'Assalam-o-Alaikum, this is an exam update from {{school}}. {{message}} You can see the details in your school account.',
            ],
            'message' => [
                'name' => 'school_office_message',
                'text' => 'Assalam-o-Alaikum, this is a message from {{school}} about {{title}}: {{message}} You can also read it in your school account.',
            ],
        ],
    ],

];
