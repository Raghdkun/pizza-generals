<?php

return [
    'url' => env('NATS_URL', 'nats://localhost:4222'),
    'host' => env('NATS_HOST', 'localhost'),
    'port' => (int) env('NATS_PORT', 4222),
    'user' => env('NATS_USER'),
    'pass' => env('NATS_PASS'),
    'token' => env('NATS_TOKEN'),
    'stream' => env('NATS_STREAM', 'NOTIFICATIONS'),
    'consumer_name' => env('NATS_CONSUMER_NAME', 'notification-consumer'),
    'timeout' => (float) env('NATS_TIMEOUT', 1.0),
    'reconnect' => (bool) env('NATS_RECONNECT', true),
    'subjects' => [
        'notification.v1.>',
        'email.v1.>',
        'change_log.v1.>',
    ],
    'streams' => [
        [
            'name' => env('NATS_STREAM', 'NOTIFICATIONS'),
            'durable' => env('NATS_CONSUMER_NAME', 'notification-consumer'),
            'filter_subject' => '>',
        ],
    ],
];
