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

#[Signature('app:notifications-consumer')]
#[Description('Обработчик очереди оповещений')]
final class NotificationsConsumer extends AbstractRabbitMQConsumer
{
    protected const MAX_ATTEMPTS = 5;

    protected function getQueue(): RabbitMQQueue
    {
        return RabbitMQQueue::Notifications;
    }

    protected function resolveActionType(AMQPMessage $message): SubscriberActionType
    {
        return match ($message->getRoutingKey()) {
            'order.' . OrderStatus::Paid->value => SubscriberActionType::SendPaymentReceipt,
            'order.' . OrderStatus::Processing->value => SubscriberActionType::SendProcessingStarted,
            'order.' . OrderStatus::Shipped->value => SubscriberActionType::SendOrderShipped,
            'order.' . OrderStatus::Cancelled->value => SubscriberActionType::SendOrderCancelled,
            default => SubscriberActionType::UndefinedAction,
        };
    }

    protected function processMessage(AMQPMessage $message): SubscriberActionStatus
    {
        // какая-то логика отправки оповещений, которая может иногда отваливаться
        return match (rand(1, 20)) {
            1 => SubscriberActionStatus::Error,
            default => SubscriberActionStatus::Success,
        };
    }
}
