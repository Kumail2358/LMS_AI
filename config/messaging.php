<?php

return [

    // Ways to reach people outside the app. Each class implements App\Messaging\Channel.
    'channels' => [
        'email' => App\Messaging\EmailChannel::class,
    ],

];
