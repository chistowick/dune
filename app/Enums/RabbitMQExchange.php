<?php

declare(strict_types=1);

namespace App\Enums;

enum RabbitMQExchange: string
{
    case Orders = 'orders.topic';
}
