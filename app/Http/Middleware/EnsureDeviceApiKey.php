<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a team's robot with a bearer API key.
 *
 * The device row determines the team; the request body never does. A robot can
 * therefore only ever report for its own team's runs -- the same isolation the
 * MQTT topic gave us, but scoped to the party that actually owns the robot.
 *
 * `last_seen_at` is refreshed at most once a minute so a device that sends a
 * few events per second does not turn every request into a write.
 */
class EnsureDeviceApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $this->bearer($request);

        if ($plain === null) {
            return $this->deny('Kunci API perangkat tidak dikirim.', 401);
        }

        $device = Device::findByApiKey($plain);

        if (! $device) {
            return $this->deny('Kunci API perangkat tidak valid.', 401);
        }

        if ($device->revoked_at !== null) {
            return $this->deny('Kunci API perangkat sudah dicabut.', 401);
        }

        if (! $device->team) {
            return $this->deny('Kunci API tidak terhubung ke tim mana pun.', 403);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        // Controllers read these instead of trusting any client-supplied id.
        $request->attributes->set('team', $device->team);
        $request->attributes->set('device', $device);

        return $next($request);
    }

    private function bearer(Request $request): ?string
    {
        $header = (string) $request->header('Authorization', '');

        if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches) !== 1) {
            return null;
        }

        $key = trim($matches[1]);

        return $key !== '' ? $key : null;
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json(['ok' => false, 'outcome' => 'rejected', 'error' => $message], $status);
    }
}
