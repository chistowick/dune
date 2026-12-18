<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Abstract\AbstractRabbitMQConsumer;
use App\Enums\OrderStatus;
use App\Enums\RabbitMQQueue;
use App\Enums\SubscriberActionStatus;
use App\Enums\SubscriberActionType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

#[Signature('app:warehouse-consumer')]
#[Description('Обработчик очереди склада')]
final class WarehouseConsumer extends AbstractRabbitMQConsumer
{
    protected function getQueue(): RabbitMQQueue
    {
        return RabbitMQQueue::Warehouse;
    }

    protected function resolveActionType(AMQPMessage $message): SubscriberActionType
    {
        return match ($message->getRoutingKey()) {
            'order.' . OrderStatus::Paid->value => SubscriberActionType::ReserveItems,
            'order.' . OrderStatus::Cancelled->value => SubscriberActionType::CancelReserveItems,
            default => SubscriberActionType::UndefinedAction,
        };
    }

    protected function processMessage(AMQPMessage $message): SubscriberActionStatus
    {
        // какая-то логика резервирования или отмены резерва товара, которая может редко нештатно отваливаться
        return match (rand(1, 40)) {
            1 => throw new RuntimeException('Страшно! Очень страшно! Если бы мы знали, что это такое... но мы не знаем, что это такое...'),
            default => SubscriberActionStatus::Success,
        };
    }
}
