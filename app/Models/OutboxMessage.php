<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OutboxMessage extends Model
{
    public const UPDATED_AT = null;

    /** @use HasFactory<\Database\Factories\OutboxMessageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
