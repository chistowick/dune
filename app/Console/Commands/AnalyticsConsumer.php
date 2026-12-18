<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Abstract\AbstractRabbitMQConsumer;
use App\Enums\RabbitMQQueue;
use App\Enums\SubscriberActionStatus;
use App\Enums\SubscriberActionType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use PhpAmqpLib\Message\AMQPMessage;

#[Signature('app:analytics-consumer')]
#[Description('Обработчик очереди аналитики')]
final class AnalyticsConsumer extends AbstractRabbitMQConsumer
{
    protected function getQueue(): RabbitMQQueue
    {
        return RabbitMQQueue::Analytics;
    }

    protected function resolveActionType(AMQPMessage $message): SubscriberActionType
    {
        return SubscriberActionType::RecordOrderMetric;
    }

    protected function processMessage(AMQPMessage $message): SubscriberActionStatus
    {
        // какая-то логика сбора статистики

        return SubscriberActionStatus::Success;
    }
}
