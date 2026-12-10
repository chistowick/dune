<?php

use App\Enums\RabbitMQExchange;
use PhpAmqpLib\Exchange\AMQPExchangeType;

return [
    'connection' => [
        'host' => env('RABBITMQ_HOST'),
        'port' => (int) env('RABBITMQ_AMQP_PORT'),
        'user' => env('RABBITMQ_USER'),
        'password' => env('RABBITMQ_PASSWORD'),
        'vhost' => env('RABBITMQ_VHOST', '/'),
    ],
    'exchanges' => [
        RabbitMQExchange::Orders->value => [
            'type' => AMQPExchangeType::TOPIC,
            'durable' => true,
            'auto_delete' => false,
        ],
    ],
    'queues' => [],
];
