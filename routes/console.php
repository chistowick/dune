<?php

declare(strict_types=1);

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function (): void {
    Order::factory()->withStatus(OrderStatus::New)->create();
})->everyMinute()
    ->description('Экспериментальный продюсер заказов для тестирования очередей');
