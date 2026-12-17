<?php

declare(strict_types=1);

namespace App\Enums;

enum RabbitMQQueue: string
{
    case Warehouse = 'warehouse';
    case Notifications = 'notifications';
    case Analytics = 'analytics';
}
