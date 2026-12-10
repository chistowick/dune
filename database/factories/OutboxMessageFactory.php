<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\RabbitMQExchange;
use App\Models\OutboxMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OutboxMessage>
 */
class OutboxMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exchange' => RabbitMQExchange::Orders->value,
            'routing_key' => 'order.' . fake()->randomElement(OrderStatus::cases())->value,
            'payload' => [
                'order_id' => fake()->numberBetween(1, 1_000_000),
            ],
            'created_at' => now(),
        ];
    }
}
