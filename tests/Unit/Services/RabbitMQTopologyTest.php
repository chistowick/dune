<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\RabbitMQExchange;
use App\Enums\RabbitMQQueue;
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
            ],
            'queues' => [],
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

    public function test_queue_setup_success(): void
    {
        [$e, $eDurable, $eAutoDelete, $eType] = [RabbitMQExchange::Orders, true, false, AMQPExchangeType::DIRECT];
        [$q, $qDurable, $qAutoDelete] = [RabbitMQQueue::Warehouse, false, true];
        [$key_1, $key_2] = ['test_key_1', 'test_key_2'];

        $topology = $this->createTopologyService(
            config: [
                'exchanges' => [
                    $e->value => [
                        'type' => $eType,
                        'durable' => $eDurable,
                        'auto_delete' => $eAutoDelete,
                    ],
                ],
                'queues' => [
                    $q->value => [
                        'durable' => $qDurable,
                        'auto_delete' => $qAutoDelete,
                        'bindings' => [
                            [
                                'exchange' => $e->value,
                                'routing_keys' => [$key_1, $key_2],
                            ],
                        ],
                    ],
                ]
            ]
        );
        $mockChannel = $this->createMockChannel();

        $mockChannel->expects($this->once())
            ->method('queue_declare')
            ->with(
                queue: $q->value,
                durable: $this->identicalTo($qDurable),
                auto_delete: $this->identicalTo($qAutoDelete),
            );

        $mockChannel->expects($this->once())
            ->method('exchange_declare')
            ->with(
                exchange: $e->value,
                type: $eType,
                durable: $this->identicalTo($eDurable),
                auto_delete: $this->identicalTo($eAutoDelete),
            );

        $queueBindParams = [];
        $mockChannel->expects($this->exactly(2))
            ->method('queue_bind')
            ->willReturnCallback(
                function (string $queue, string $exchange, string $routing_key) use (&$queueBindParams): void {
                    $queueBindParams[] = [$queue, $exchange, $routing_key];
                }
            );

        $topology->setupQueue($mockChannel, $q);

        $this->assertSame(
            expected: [[$q->value, $e->value, $key_1], [$q->value, $e->value, $key_2]],
            actual: $queueBindParams,
            message: "Метод 'queue_bind' вызывался некорректно или с неправильными данными"
        );
    }

    public function test_queue_setup_without_bindings_success(): void
    {
        [$q, $qDurable, $qAutoDelete] = [RabbitMQQueue::Warehouse, false, true];

        $topology = $this->createTopologyService(
            config: [
                'queues' => [
                    $q->value => [
                        'durable' => $qDurable,
                        'auto_delete' => $qAutoDelete,
                        'bindings' => [],
                    ],
                ]
            ]
        );
        $mockChannel = $this->createMockChannel();

        $mockChannel->expects($this->once())
            ->method('queue_declare')
            ->with(
                queue: $q->value,
                durable: $this->identicalTo($qDurable),
                auto_delete: $this->identicalTo($qAutoDelete),
            );

        $mockChannel->expects($this->never())
            ->method('exchange_declare');

        $mockChannel->expects($this->never())
            ->method('queue_bind');

        $topology->setupQueue($mockChannel, $q);
    }

    #[DataProvider('invalidQueueConfigProvider')]
    public function test_queue_setup_error_with_invalid_queue_config(
        RabbitMQQueue $q,
        array $qConfig,
        string $expectedErrorMessage,
    ): void {
        $topology = $this->createTopologyService(
            config: [
                'queues' => $qConfig,
            ]
        );
        $mockChannel = $this->createMockChannel();

        // ничего и никогда, потому что валидация происходит до любых манипуляций
        $mockChannel->expects($this->never())
            ->method($this->anything());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedErrorMessage);

        $topology->setupQueue($mockChannel, $q);
    }

    public static function invalidQueueConfigProvider(): iterable
    {
        return [
            'auto_delete missed' => [
                RabbitMQQueue::Warehouse,
                [
                    RabbitMQQueue::Warehouse->value => [
                        'durable' => true,
                        'bindings' => [],
                    ],
                ],
                'Не установлена конфигурация очереди [' . RabbitMQQueue::Warehouse->value . ']',
            ],
            'durable missed' => [
                RabbitMQQueue::Analytics,
                [
                    RabbitMQQueue::Analytics->value => [
                        'auto_delete' => false,
                        'bindings' => [],
                    ],
                ],
                'Не установлена конфигурация очереди [' . RabbitMQQueue::Analytics->value . ']',
            ],
            'binding missed' => [
                RabbitMQQueue::Notifications,
                [
                    RabbitMQQueue::Notifications->value => [
                        'durable' => true,
                        'auto_delete' => false,
                    ],
                ],
                'Не установлена конфигурация очереди [' . RabbitMQQueue::Notifications->value . ']',
            ],
            'binding isset but is not array' => [
                RabbitMQQueue::Warehouse,
                [
                    RabbitMQQueue::Warehouse->value => [
                        'durable' => true,
                        'auto_delete' => false,
                        'bindings' => '',
                    ],
                ],
                'Привязки очереди [' . RabbitMQQueue::Warehouse->value . '] в конфигурации должны быть массивом',
            ],
            'undefined exchange' => [
                RabbitMQQueue::Warehouse,
                [
                    RabbitMQQueue::Warehouse->value => [
                        'durable' => true,
                        'auto_delete' => false,
                        'bindings' => [
                            [
                                'exchange' => 'not_existed_exchange',
                                'routing_keys' => [
                                    'order.*'
                                ],
                            ]
                        ],
                    ],
                ],
                'Неизвестное имя обменника [not_existed_exchange] для очереди [' . RabbitMQQueue::Warehouse->value . ']',
            ],
            'empty exchange' => [
                RabbitMQQueue::Notifications,
                [
                    RabbitMQQueue::Notifications->value => [
                        'durable' => true,
                        'auto_delete' => false,
                        'bindings' => [
                            [
                                'exchange' => '',
                                'routing_keys' => [
                                    'order.*'
                                ],
                            ]
                        ],
                    ],
                ],
                'Привязки очереди [' . RabbitMQQueue::Notifications->value . '] в конфигурации должны иметь непустые значения',
            ],
            'empty routing_keys' => [
                RabbitMQQueue::Notifications,
                [
                    RabbitMQQueue::Notifications->value => [
                        'durable' => true,
                        'auto_delete' => false,
                        'bindings' => [
                            [
                                'exchange' => RabbitMQExchange::Orders->value,
                                'routing_keys' => [],
                            ]
                        ],
                    ],
                ],
                'Привязки очереди [' . RabbitMQQueue::Notifications->value . '] в конфигурации должны иметь непустые значения',
            ],
        ];
    }
}
