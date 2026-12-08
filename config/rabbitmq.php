<?php

return [
    'connection' => [
        'host' => env('RABBITMQ_HOST'),
        'port' => (int) env('RABBITMQ_AMQP_PORT'),
        'user' => env('RABBITMQ_USER'),
        'password' => env('RABBITMQ_PASSWORD'),
        'vhost' => env('RABBITMQ_VHOST', '/'),
    ],
    'exchanges' => [
        'orders' => 'orders.topic',
    ],
    'queues' => [],
];
