<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Jobs\ProcessOrder;
use App\Models\Order;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    $order = Order::factory()->withStatus(OrderStatus::New)->create();

    ProcessOrder::dispatch($order)->onQueue('orders');
})->everyMinute()
    ->description('Экспериментальный продюсер заказов для тестирования очередей');
