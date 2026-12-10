<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\RabbitMQExchange;
use App\Models\Order;
use App\Models\OutboxMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

#[Signature('app:orders-create-and-move')]
#[Description('Экспериментальный продюсер событий с заказами')]
class OrdersCreateAndMove extends Command
{
    public function handle(): int
    {
        try {
            DB::transaction(function (): void {
                $orders = collect();

                // 'shipped' заказы переходят в 'delivered' или 'cancelled'
                Order::query()
                    ->where('status', OrderStatus::Shipped)
                    ->each(function (Order $order) use (&$orders) {
                        $newStatus = match (rand(1, 100)) {
                            1       => OrderStatus::Cancelled,
                            default => OrderStatus::Delivered,
                        };

                        $order->status = $newStatus;
                        $order->save();
                        $orders->push($order);
                    });

                // 'processing' заказы переходят в 'shipped' или 'cancelled'
                Order::query()
                    ->where('status', OrderStatus::Processing)
                    ->each(function (Order $order) use (&$orders) {
                        $newStatus = match (rand(1, 50)) {
                            1       => OrderStatus::Cancelled,
                            default => OrderStatus::Shipped,
                        };

                        $order->status = $newStatus;
                        $order->save();
                        $orders->push($order);
                    });

                // 'paid' заказы переходят в 'processing'
                Order::query()
                    ->where('status', OrderStatus::Paid)
                    ->each(function (Order $order) use (&$orders) {
                        $order->status = OrderStatus::Processing;
                        $order->save();

                        $orders->push($order);
                    });

                // 'pending_payment' заказы переходят в 'paid' или 'cancelled'
                Order::query()
                    ->where('status', OrderStatus::PendingPayment)
                    ->each(function (Order $order) use (&$orders) {
                        $newStatus = match (rand(1, 30)) {
                            1       => OrderStatus::Cancelled,
                            default => OrderStatus::Paid,
                        };

                        $order->status = $newStatus;
                        $order->save();
                        $orders->push($order);
                    });

                // 'new' заказы переходят в 'pending_payment' или 'cancelled'
                Order::query()
                    ->where('status', OrderStatus::New)
                    ->each(function (Order $order) use (&$orders) {
                        $newStatus = match (rand(1, 30)) {
                            1       => OrderStatus::Cancelled,
                            default => OrderStatus::PendingPayment,
                        };

                        $order->status = $newStatus;
                        $order->save();
                        $orders->push($order);
                    });

                // создаем новые заказы
                $newOrders = Order::factory()->count(2)->withStatus(OrderStatus::New)->create();
                $newOrders->each(function (Order $order) use (&$orders) {
                    $orders->push($order);
                });

                $exchange = RabbitMQExchange::Orders->value;
                $messages = $orders->map(fn(Order $order) => [
                    'exchange' => $exchange,
                    'routing_key' => 'order.' . $order->status->value,
                    'payload' => json_encode(['order_id' => $order->id]),
                ])->toArray();

                OutboxMessage::insert($messages);
            });
        } catch (\Throwable $th) {
            $errorMessage = 'Ошибка при генерации тестовых заказов.';
            Log::error(
                message: $errorMessage,
                context: [
                    'message' => $th->getMessage(),
                    'file' => Str::after($th->getFile(), base_path() . DIRECTORY_SEPARATOR),
                    'line' => $th->getLine(),
                ],
            );
            $this->error("{$errorMessage}: {$th->getMessage()}");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
