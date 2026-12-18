<?php

declare(strict_types=1);

namespace App\Console\Commands\Abstract;

use App\Enums\RabbitMQQueue;
use App\Enums\SubscriberActionStatus;
use App\Enums\SubscriberActionType;
use App\Models\SubscriberActionLog;
use App\Services\RabbitMQTopology;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Message\AMQPMessage;

abstract class AbstractRabbitMQConsumer extends Command
{
    protected const MEMORY_LIMIT_BYTES = 64 * 1024 * 1024;
    protected const MAX_ATTEMPTS = 3;

    abstract protected function getQueue(): RabbitMQQueue;
    abstract protected function resolveActionType(AMQPMessage $message): SubscriberActionType;
    abstract protected function processMessage(AMQPMessage $message): SubscriberActionStatus;

    public function handle(
        AbstractConnection $connection,
        RabbitMQTopology $rabbitMQTopology,
    ): int {
        // настраиваем безопасное прерывание из CLI и supervisor (требуется pcntl-расширение)
        /** @var AMQPChannel|null $ch */
        $ch = null;
        $this->trap([SIGTERM, SIGINT], function () use (&$ch): void {
            $ch?->stopConsume();
        });

        try {
            $ch = $connection->channel();

            $queue = $this->getQueue();
            $rabbitMQTopology->setupQueue($ch, $queue);

            $ch->basic_qos(
                prefetch_size: 0, // без ограничений по размеру байтов
                prefetch_count: 1, // не более одного неподтвержденного сообщения на консьюмера
                a_global: false // считать, что лимит указан для каждого консьюмера персонально
            );

            $consumerTag = sprintf(
                '%s_%s_pid:%d',
                $queue->value,
                now()->format('Y-m-d_H:i:s'),
                getmypid(),
            );
            $consumerCallback = function (AMQPMessage $message) use (&$ch): void {
                $this->handleMessage($message);

                // на всякий случай проконтролируем память
                if (memory_get_usage(real_usage: true) >= static::MEMORY_LIMIT_BYTES) {
                    $ch?->stopConsume();
                }
            };

            // регистрация консьюмера (без запуска чтения)
            $ch->basic_consume(
                queue: $queue->value,
                consumer_tag: $consumerTag, // идентификатор консьюмера
                no_local: false, // неподдерживаемый RabbitMQ исторический флаг AMQP 0-9-1 (игнорируется в любом случае)
                no_ack: false, // ждать ручного подтверждения обработки сообщения от консьюмера
                exclusive: false, // разрешить другим консьюмерам подключаться к этой очереди
                nowait: false, // ждать от брокера синхронного подтверждения подписки
                callback: $consumerCallback
            );

            /**
             * под капотом бесконечный цикл прослушивания, работающий
             * пока в данном канале есть активные консьюмеры
             * и не было сигнала прерывания скрипта извне, меняющего флаг 'stopConsume'
             */
            $ch->consume();
        } catch (AMQPExceptionInterface $e) {
            $errorMessage = 'Ошибка RabbitMQ при обработке сообщения';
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
            $errorMessage = 'Непредвиденная ошибка при обработке сообщения из RabbitMQ';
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

    private function handleMessage(AMQPMessage $message): void
    {
        $queue = $this->getQueue();

        $messageId = $message->has('message_id') ? $message->get('message_id') : null;
        if (empty($messageId)) {
            $errorMessage = 'Не указан message_id сообщения из RabbitMQ';
            Log::channel('rabbitmq')
                ->error(
                    message: $errorMessage,
                    context: [
                        'queue' => $queue->value,
                        'routing_key' => $message->getRoutingKey(),
                        'body' => $message->getBody(),
                    ],
                );

            $this->error($errorMessage);

            // сообщаем, что сообщение необработано, но в очередь его возвращать не нужно
            $message->nack(requeue: false);

            return;
        }

        // Если message_id сообщения указан, то проверяем дубликаты (по наличию успешной обработки)
        $alreadyProcessed = SubscriberActionLog::query()
            ->where([
                'queue' => $queue,
                'message_id' => $messageId,
                'action_status' => SubscriberActionStatus::Success,
            ])->exists();
        if ($alreadyProcessed) {
            $warningMessage = 'Дубликат сообщения из RabbitMQ';
            Log::channel('rabbitmq')
                ->warning(
                    message: $warningMessage,
                    context: [
                        'queue' => $queue->value,
                        'routing_key' => $message->getRoutingKey(),
                        'message_id' => $messageId,
                        'body' => $message->getBody(),
                    ],
                );

            $this->warn($warningMessage);

            // подтверждаем, что сообщение обработано и его можно удалить
            $message->ack();

            return;
        }

        // определяем были ли уже неудачные попытки обработки сообщения из этой очереди
        $prevErrors = SubscriberActionLog::query()
            ->where([
                'queue' => $queue,
                'message_id' => $messageId,
                'action_status' => SubscriberActionStatus::Error,
            ])->count();
        $attempt = $prevErrors + 1;

        // пробуем обработать сообщение
        try {
            $actionStatus = $this->processMessage($message);
        } catch (\Throwable $th) {
            $errorMessage = 'Ошибка при обработке сообщения из RabbitMQ';
            Log::channel('rabbitmq')
                ->error(
                    message: $errorMessage,
                    context: [
                        'queue' => $queue->value,
                        'routing_key' => $message->getRoutingKey(),
                        'body' => $message->getBody(),
                        'th_message' => $th->getMessage(),
                        'file' => Str::after($th->getFile(), base_path() . DIRECTORY_SEPARATOR),
                        'line' => $th->getLine(),
                    ],
                );

            $this->error($errorMessage);

            $actionStatus = SubscriberActionStatus::Error;
        }

        $payload = json_decode($message->getBody(), true) ?? [];
        $orderId = Arr::get($payload, 'order_id');

        SubscriberActionLog::query()
            ->create([
                'queue' => $queue,
                'message_payload' => $message->getBody(),
                'action_type' => $this->resolveActionType($message),
                'message_id' => $messageId,
                'action_status' => $actionStatus,
                'attempt' => $attempt,
                'order_id' => $orderId,
            ]);

        if ($actionStatus === SubscriberActionStatus::Success) {
            $message->ack();
        } else {
            $needRequeue = $attempt < static::MAX_ATTEMPTS;
            $message->nack(requeue: $needRequeue);
        }
    }
}
