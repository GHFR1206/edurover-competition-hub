<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the MQTT broker may call the broker API.
 *
 * The Docker network is trusted, but an allow-list keeps the endpoints from
 * being reachable if the origin is ever published. In the test suite and on
 * `artisan`, no HTTP client exists, so the check is skipped.
 */
class EnsureMqttBroker
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('nanorobotic.mqtt.auth_allowed_ips', []);

        if ($allowed !== [] && ! app()->runningUnitTests() && ! app()->runningInConsole()) {
            $ip = $request->ip();

            if (! in_array($ip, $allowed, true)) {
                return response()->json(['ok' => false, 'error' => 'Hanya broker yang boleh memanggil endpoint ini.'], 403);
            }
        }

        return $next($request);
    }
}
