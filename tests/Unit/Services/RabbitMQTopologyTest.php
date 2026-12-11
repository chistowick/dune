<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\RabbitMQExchange;
use App\Services\RabbitMQTopology;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Exchange\AMQPExchangeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RabbitMQTopology::class)]
final class RabbitMQTopologyTest extends TestCase
{
    private function createTopologyService(array $config = []): RabbitMQTopology
    {
        $defaultConfig = [
            'exchanges' => [
                RabbitMQExchange::Orders->value => [
                    'type' => AMQPExchangeType::TOPIC,
                    'durable' => true,
                    'auto_delete' => false,
                ],
            ]
        ];

        return new RabbitMQTopology(array_merge($defaultConfig, $config));
    }

    private function createMockChannel(): MockObject&AMQPChannel
    {
        return $this->createMock(AMQPChannel::class);
    }

    #[DataProvider('correctExchangeConfigProvider')]
    public function test_exchange_declare_success(
        string $type,
        bool $durable,
        bool $autoDelete
    ): void {
        $exchange = RabbitMQExchange::Orders;
        $topology = $this->createTopologyService(
            config: [
                'exchanges' => [
                    $exchange->value => [
                        'type' => $type,
                        'durable' => $durable,
                        'auto_delete' => $autoDelete,
                    ],
                ]
            ]
        );
        $mockChannel = $this->createMockChannel();

        $mockChannel->expects($this->once())
            ->method('exchange_declare')
            ->with(
                exchange: $exchange->value,
                type: $type,
                durable: $this->identicalTo($durable),
                auto_delete: $this->identicalTo($autoDelete),
            );

        $topology->declareExchange($mockChannel, $exchange);
    }

    public static function correctExchangeConfigProvider(): iterable
    {
        return [
            'config №1' => [AMQPExchangeType::TOPIC, true, false],
            'config №2' => [AMQPExchangeType::DIRECT, true, true],
            'config №3' => [AMQPExchangeType::FANOUT, false, false],
            'config №4' => [AMQPExchangeType::HEADERS, false, true],
        ];
    }

    public function test_declare_exchange_skips_if_already_declared(): void
    {
        $topology = $this->createTopologyService();
        $mockChannel = $this->createMockChannel();

        $mockChannel->expects($this->once())
            ->method('exchange_declare');

        $exchange = RabbitMQExchange::Orders;
        $topology->declareExchange($mockChannel, $exchange);
        $topology->declareExchange($mockChannel, $exchange);
    }

    #[DataProvider('invalidExchangeConfigProvider')]
    public function test_declare_exchange_error_if_config_incorrect(
        array $config,
    ): void {
        $exchange = RabbitMQExchange::Orders;
        $expectedErrorMessage = "Не установлена конфигурация обменника [{$exchange->value}]";
        $topology = $this->createTopologyService(
            config: [
                'exchanges' => $config,
            ]
        );
        $mockChannel = $this->createMockChannel();

        $mockChannel->expects($this->never())
            ->method('exchange_declare');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedErrorMessage);

        $topology->declareExchange($mockChannel, $exchange);
    }

    public static function invalidExchangeConfigProvider(): iterable
    {
        return [
            'auto_delete missed' => [
                [
                    RabbitMQExchange::Orders->value => [
                        'type' => AMQPExchangeType::TOPIC,
                        'durable' => true,
                    ],
                ],
            ],
            'durable missed' => [
                [
                    RabbitMQExchange::Orders->value => [
                        'type' => AMQPExchangeType::TOPIC,
                        'auto_delete' => false,
                    ],
                ],
            ],
            'type missed' => [
                [
                    RabbitMQExchange::Orders->value => [
                        'durable' => true,
                        'auto_delete' => false,
                    ],
                ],
            ],
            'whole exchange missed' => [
                [],
            ],
        ];
    }
}
