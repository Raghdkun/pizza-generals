<?php

namespace App\Providers;

use App\Services\ChangeLogs\ChangeLogHandler;
use App\Services\Emails\EmailHandler;
use App\Services\EventConsume\EventRouter;
use App\Services\EventConsume\HandlerInterface;
use App\Services\EventConsume\NatsClientFactory;
use App\Services\EventConsume\NotificationsConsumer;
use App\Services\Notifications\FirebaseMessagingService;
use App\Services\Notifications\NotificationHandler;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(NatsClientFactory::class, function () {
            return NatsClientFactory::fromConfig();
        });

        $this->app->singleton(FirebaseMessagingService::class, function () {
            return FirebaseMessagingService::fromConfig(app('log'));
        });

        $this->app->singleton(EventRouter::class, function ($app) {
            return new EventRouter([
                $app->make(NotificationHandler::class),
                $app->make(EmailHandler::class),
                $app->make(ChangeLogHandler::class),
            ]);
        });

        $this->app->singleton(NotificationsConsumer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (!$this->app->runningUnitTests() && config('broadcasting.default') === 'null') {
            Log::warning('Broadcasting connection is set to "null". Real-time notifications via Reverb will not work.');
        }
    }
}
