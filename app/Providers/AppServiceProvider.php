<?php

namespace App\Providers;

use App\Events\RunStatusChanged;
use App\Listeners\PublishArenaCurrentRun;
use App\Services\Mqtt\MqttPublisher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MqttPublisher::class, fn () => MqttPublisher::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Tell the arena's ESP32 which run to time next. Best-effort: the
        // listener swallows broker errors so a status change never fails.
        Event::listen(RunStatusChanged::class, PublishArenaCurrentRun::class);
    }
}
