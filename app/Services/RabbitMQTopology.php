<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RabbitMQExchange;
use App\Enums\RabbitMQQueue;
use Illuminate\Support\Arr;
use PhpAmqpLib\Channel\AMQPChannel;
use RuntimeException;

class RabbitMQTopology
{
    /** @var array<string, true> */
    private array $declaredExchanges = [];

    public function __construct(
        private readonly array $config,
    ) {}

    /**
     * @throws RuntimeException
     */
    public function declareExchange(
        AMQPChannel $ch,
        RabbitMQExchange $exchange,
    ): void {
        if (isset($this->declaredExchanges[$exchange->value])) {
            return;
        }

        $exchConf = $this->getExchangeConfig($exchange);

        $ch->exchange_declare(
            exchange: $exchange->value,
            type: $exchConf['type'],
            durable: $exchConf['durable'],
            auto_delete: $exchConf['auto_delete'],
        );

        $this->declaredExchanges[$exchange->value] = true;
    }

    /**
     * @throws RuntimeException
     */
    private function getExchangeConfig(RabbitMQExchange $exchange): array
    {
        $exchConf = Arr::get($this->config, 'exchanges', [])[$exchange->value] ?? [];
        if (! isset($exchConf['type'], $exchConf['durable'], $exchConf['auto_delete'])) {
            throw new RuntimeException(
                "Не установлена конфигурация обменника [{$exchange->value}]"
            );
        }

        return $exchConf;
    }

    /**
     * @throws RuntimeException
     */
    private function declareQueue(
        AMQPChannel $ch,
        RabbitMQQueue $queue,
    ): void {
        $qConf = $this->getQueueConfig($queue);

        $ch->queue_declare(
            queue: $queue->value,
            durable: $qConf['durable'],
            auto_delete: $qConf['auto_delete'],
        );
    }

    /**
     * @throws RuntimeException
     */
    private function bindQueue(
        AMQPChannel $ch,
        RabbitMQQueue $queue,
    ): void {
        $qConf = $this->getQueueConfig($queue);

        foreach ($qConf['bindings'] as $binding) {
            $exchange = RabbitMQExchange::from($binding['exchange']);

            // убеждаемся, что обменник объявлен
            $this->declareExchange($ch, $exchange);

            foreach ($binding['routing_keys'] as $routingKey) {
                $ch->queue_bind(
                    queue: $queue->value,
                    exchange: $exchange->value,
                    routing_key: $routingKey,
                );
            }
        }
    }

    /**
     * @throws RuntimeException
     */
    private function getQueueConfig(RabbitMQQueue $queue): array
    {
        $qConf = Arr::get($this->config, 'queues', [])[$queue->value] ?? [];
        if (! isset($qConf['bindings'], $qConf['durable'], $qConf['auto_delete'])) {
            throw new RuntimeException(
                "Не установлена конфигурация очереди [{$queue->value}]"
            );
        }

        if (! is_array($qConf['bindings'])) {
            throw new RuntimeException(
                "Привязки очереди [{$queue->value}] в конфигурации должны быть массивом"
            );
        }

        foreach ($qConf['bindings'] as $binding) {
            if (empty($binding['exchange']) || empty($binding['routing_keys'])) {
                throw new RuntimeException(
                    "Привязки очереди [{$queue->value}] в конфигурации должны иметь непустые значения"
                );
            }

            $exchange = RabbitMQExchange::tryFrom($binding['exchange']);
            if (empty($exchange)) {
                throw new RuntimeException(
                    "Неизвестное имя обменника [{$binding['exchange']}] для очереди [{$queue->value}]"
                );
            }
        }

        return $qConf;
    }

    /**
     * @throws RuntimeException
     */
    public function setupQueue(
        AMQPChannel $ch,
        RabbitMQQueue $queue,
    ): void {
        $this->declareQueue($ch, $queue);
        $this->bindQueue($ch, $queue);
    }
}
