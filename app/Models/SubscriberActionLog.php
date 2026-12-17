<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RabbitMQQueue;
use App\Enums\SubscriberActionStatus;
use App\Enums\SubscriberActionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'queue',
    'message_payload',
    'action_type',
    'message_id',
    'action_status',
    'attempt',
    'order_id'
])]
class SubscriberActionLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'queue' => RabbitMQQueue::class,
            'action_type' => SubscriberActionType::class,
            'action_status' => SubscriberActionStatus::class,
            'attempt' => 'integer',
        ];
    }
}
