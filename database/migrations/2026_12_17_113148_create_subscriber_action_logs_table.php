<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscriber_action_logs', function (Blueprint $table) {
            $table->id();

            $table->string('queue')
                ->nullable(false)
                ->comment('Имя очереди');

            $table->text('message_payload')
                ->comment('Тело сообщения');

            $table->string('action_type')
                ->nullable(false)
                ->comment('Тип обработки события');

            $table->string('message_id')
                ->nullable(false)
                ->comment('ID сообщения для реализации идемпотентности');

            $table->string('action_status')
                ->nullable(false)
                ->comment('Результат обработки события');

            $table->tinyInteger('attempt')
                ->nullable(false)
                ->comment('Номер попытки');

            $table->foreignId('order_id')
                ->constrained()
                ->cascadeOnDelete()
                ->cascadeOnUpdate()
                ->comment('ID заказа');

            $table->timestamp('created_at')
                ->useCurrent();

            $table->index(['queue', 'order_id']);
            $table->index('message_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriber_action_logs');
    }
};
