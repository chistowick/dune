<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\RabbitMQTopology;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Connection\AMQPStreamConnection;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            AbstractConnection::class,
            function (Application $app): AbstractConnection {
                /** @var Repository $config */
                $config = $app->make(Repository::class);
                $connectionConfig = $config->get('rabbitmq.connection');

                return new AMQPStreamConnection(
                    host: $connectionConfig['host'],
                    port: $connectionConfig['port'],
                    user: $connectionConfig['user'],
                    password: $connectionConfig['password'],
                    vhost: $connectionConfig['vhost'],
                );
            }
        );

        $this->app->bind(
            RabbitMQTopology::class,
            function (Application $app): RabbitMQTopology {
                /** @var Repository $config */
                $config = $app->make(Repository::class);

                return new RabbitMQTopology(
                    config: $config->get('rabbitmq', []),
                );
            }
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
