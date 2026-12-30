<?php

return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        // The live chat. Without it the chat still works, but asks for news every few seconds.
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            // How PHP reaches the WebSocket server.
            'options' => [
                'host' => env('REVERB_HOST', '127.0.0.1'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            // Nobody should wait for a WebSocket server that is down.
            'client_options' => ['connect_timeout' => 1, 'timeout' => 3],
            // How a browser reaches it. Default: the address of the page itself, path /app.
            'browser' => [
                'host' => env('REVERB_BROWSER_HOST'),
                'port' => env('REVERB_BROWSER_PORT'),
            ],
        ],

        'log' => ['driver' => 'log'],

        'null' => ['driver' => 'null'],

    ],

];
