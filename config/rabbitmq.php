<?php

use App\Enums\OrderStatus;
use App\Enums\RabbitMQExchange;
use App\Enums\RabbitMQQueue;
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
    'queues' => [
        RabbitMQQueue::Warehouse->value => [
            'durable' => true,
            'auto_delete' => false,
            'bindings' => [
                [
                    'exchange' => RabbitMQExchange::Orders->value,
                    'routing_keys' => [
                        'order.' . OrderStatus::Paid->value,
                        'order.' . OrderStatus::Cancelled->value,
                    ],
                ],
            ],
        ],
        RabbitMQQueue::Notifications->value => [
            'durable' => true,
            'auto_delete' => false,
            'bindings' => [
                [
                    'exchange' => RabbitMQExchange::Orders->value,
                    'routing_keys' => [
                        'order.' . OrderStatus::Paid->value,
                        'order.' . OrderStatus::Processing->value,
                        'order.' . OrderStatus::Shipped->value,
                        'order.' . OrderStatus::Cancelled->value,
                    ],
                ],
            ],
        ],
        RabbitMQQueue::Analytics->value => [
            'durable' => true,
            'auto_delete' => false,
            'bindings' => [
                [
                    'exchange' => RabbitMQExchange::Orders->value,
                    'routing_keys' => [
                        'order.*',
                    ],
                ],
            ],
        ],
    ],
];
