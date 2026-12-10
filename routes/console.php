<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:orders-create-and-move')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->description('Экспериментальный продюсер заказов для экспериментов');
