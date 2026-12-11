<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RabbitMQExchange;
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
}
