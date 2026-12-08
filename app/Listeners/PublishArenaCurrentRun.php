<?php

namespace App\Listeners;

use App\Events\RunStatusChanged;
use App\Services\Mqtt\ArenaTopics;

/**
 * Pushes the arena's current run to its ESP32 whenever a run changes.
 *
 * Published retained: a device that reconnects (WiFi drop, reboot, power
 * cycle) immediately learns what to time without asking. Publishing is
 * best-effort -- a broker outage must never fail an operator's request.
 */
class PublishArenaCurrentRun
{
    public function handle(RunStatusChanged $event): void
    {
        if (! config('nanorobotic.mqtt.enabled') || app()->runningUnitTests()) {
            return;
        }

        $arena = $event->run->arena;

        if (! $arena) {
            return;
        }

        ArenaTopics::publishQuietly(
            ArenaTopics::outbound($arena, 'current-run'),
            ArenaTopics::currentRunMessage($arena),
            retain: true,
        );
    }
}
