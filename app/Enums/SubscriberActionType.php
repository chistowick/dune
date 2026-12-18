<?php

declare(strict_types=1);

namespace App\Enums;

enum SubscriberActionType: string
{
    // Действия обработчика очереди склада (Warehouse)
    case ReserveItems = 'reserve_items';
    case CancelReserveItems = 'cancel_reserve_items';

    // Действия обработчика очереди уведомлений (Notifications)
    case SendPaymentReceipt = 'send_payment_receipt';
    case SendProcessingStarted = 'send_processing_started';
    case SendOrderShipped = 'send_order_shipped';
    case SendOrderCancelled = 'send_order_cancelled';

    // Действия обработчика очереди аналитики (Analytics)
    case RecordOrderMetric = 'record_order_metric';

    case UndefinedAction = 'undefined_action';
}
