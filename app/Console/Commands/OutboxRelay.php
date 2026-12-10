<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\RabbitMQExchange;
use App\Models\OutboxMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

#[Signature('app:outbox-relay')]
#[Description('Обработчик сообщений предназначенных для отправки в RabbitMQ')]
class OutboxRelay extends Command
{
    private const BATCH_SIZE = 100;
    private const MEMORY_LIMIT_BYTES = 64 * 1024 * 1024;

    public function handle(AbstractConnection $connection): int
    {
        // настраиваем безопасное прерывание из CLI и supervisor (требуется pcntl-расширение)
        $shouldRun = true;
        $this->trap([SIGTERM, SIGINT], function () use (&$shouldRun): void {
            $shouldRun = false;
        });

        $declaredExchanges = [];
        $allExchConf = config('rabbitmq.exchanges', []);

        try {
            $ch = $connection->channel();

            // включаем режим подтверждения доставки сообщений и настраиваем обработчик NACK
            $ch->confirm_select();
            $ch->set_nack_handler(function (): never {
                throw new RuntimeException('RabbitMQ отклонил сообщение (NACK)');
            });

            while ($shouldRun) {
                $processedItemsCount = DB::transaction(
                    function () use ($ch, &$declaredExchanges, $allExchConf): int {
                        $messages = OutboxMessage::query()
                            ->orderBy('id')
                            ->limit(self::BATCH_SIZE)
                            ->lock('FOR UPDATE SKIP LOCKED')
                            ->get();

                        if ($messages->isEmpty()) {
                            return 0;
                        }

                        foreach ($messages as $message) {
                            /** @var OutboxMessage $message */

                            $exchName = $message->exchange;
                            if (! isset($declaredExchanges[$exchName])) {
                                if (empty(RabbitMQExchange::tryFrom($exchName))) {
                                    throw new RuntimeException(
                                        "Неизвестное имя обменника [{$exchName}]"
                                    );
                                }

                                $exchConf = $allExchConf[$exchName] ?? null;
                                if (empty($exchConf) || (! isset($exchConf['type'], $exchConf['durable'], $exchConf['auto_delete']))) {
                                    throw new RuntimeException(
                                        "Не установлена конфигурация обменника [{$exchName}]"
                                    );
                                }

                                $ch->exchange_declare(
                                    exchange: $exchName,
                                    type: $exchConf['type'],
                                    durable: $exchConf['durable'],
                                    auto_delete: $exchConf['auto_delete'],
                                );

                                $declaredExchanges[$exchName] = true;
                            }

                            $ch->batch_basic_publish(
                                message: new AMQPMessage(
                                    body: json_encode($message->payload),
                                    properties: [
                                        'content_type' => 'application/json',
                                        'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                                        'timestamp' => time(),
                                        'message_id' => "outbox_id:{$message->id}",
                                    ]
                                ),
                                exchange: $message->exchange,
                                routing_key: $message->routing_key,
                            );
                        }

                        $ch->publish_batch();

                        // ждём стутусы доставки всех отправленных сообщений в обменник
                        $ch->wait_for_pending_acks(timeout: 5);

                        // если отправка в RabbitMQ прошла без ошибок и NACK, то удаляем записи
                        OutboxMessage::query()
                            ->whereIn('id', $messages->pluck('id'))
                            ->delete();

                        return $messages->count();
                    }
                );

                if ($processedItemsCount === 0) {
                    sleep(1);
                }

                // на всякий случай проконтролируем память
                if (memory_get_usage(real_usage: true) >= self::MEMORY_LIMIT_BYTES) {
                    break;
                }
            }
        } catch (AMQPExceptionInterface $e) {
            $errorMessage = 'Ошибка RabbitMQ при отправке сообщения о заказе';
            Log::channel('rabbitmq')
                ->error(
                    message: $errorMessage,
                    context: [
                        'message' => $e->getMessage(),
                        'code' => $e->getCode(),
                    ],
                );

            $this->error("{$errorMessage}: {$e->getMessage()}");
            return self::FAILURE;
        } catch (\Throwable $th) {
            $errorMessage = 'Непредвиденная ошибка при отправке сообщения о заказе';
            Log::channel('rabbitmq')
                ->error(
                    message: $errorMessage,
                    context: [
                        'message' => $th->getMessage(),
                        'file' => Str::after($th->getFile(), base_path() . DIRECTORY_SEPARATOR),
                        'line' => $th->getLine(),
                    ],
                );

            $this->error("{$errorMessage}: {$th->getMessage()}");
            return self::FAILURE;
        } finally {
            if (isset($ch)) {
                $ch->close();
            }

            $connection->close();
        }

        return self::SUCCESS;
    }
}
