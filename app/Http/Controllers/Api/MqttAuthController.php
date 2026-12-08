<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArenaDevice;
use App\Services\Mqtt\ArenaTopics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Broker-facing endpoints used by mosquitto-go-auth.
 *
 * The broker posts every CONNECT and every PUBLISH/SUBSCRIBE here and only
 * lets the client through on a 2xx response. Because the topic layout embeds
 * the arena UUID (`arena/{uuid}/...`) and the username is bound to one arena,
 * a device can never publish into another arena's namespace.
 */
class MqttAuthController extends Controller
{
    /** Username/password check on CONNECT. */
    public function authenticate(Request $request): JsonResponse
    {
        $username = (string) $request->input('username', '');
        $password = (string) $request->input('password', '');

        // Brute-force guard. The broker forwards every request from a single
        // IP, so the key includes the username: a per-IP cap alone would
        // throttle the whole event, while per-username only punishes one
        // misbehaving device. A successful login clears the counter, so a
        // legitimate device is never locked out.
        $key = $this->throttleKey($request, $username);
        $limit = max(1, (int) config('nanorobotic.mqtt.auth_rate_limit', 60));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json([
                'ok' => false,
                'error' => 'Terlalu banyak percobaan masuk. Coba lagi sebentar lagi.',
            ], 429);
        }

        $response = $this->attempt($username, $password);

        if ($response->getStatusCode() >= 400) {
            RateLimiter::hit($key, 60);
        } else {
            RateLimiter::clear($key);
        }

        return $response;
    }

    /** Validate a hub or device credential. */
    private function attempt(string $username, string $password): JsonResponse
    {
        if ($this->isHub($username, $password)) {
            return response()->json(['ok' => true]);
        }

        $device = $this->device($username);

        if (! $device) {
            return $this->deny('Kredensial perangkat tidak valid.');
        }

        if (! $device->verifyPassword($password)) {
            return $this->deny('Kredensial perangkat tidak valid.');
        }

        if (! $device->arena->is_active) {
            return $this->deny('Arena sedang nonaktif.');
        }

        $device->forceFill(['last_auth_at' => now()])->saveQuietly();

        return response()->json(['ok' => true]);
    }

    private function throttleKey(Request $request, string $username): string
    {
        return 'mqtt-auth:'.$request->ip().':'.Str::lower($username);
    }

    /**
     * The hub account may read every arena and publish commands; devices are
     * never superusers.
     */
    public function superuser(Request $request): JsonResponse
    {
        $username = (string) $request->input('username', '');

        if ($this->isHubUsername($username)) {
            return response()->json(['ok' => true]);
        }

        return $this->deny('Tidak ada pengguna super.');
    }

    /**
     * Publish/subscribe authorisation.
     *
     * `acc` follows Mosquitto: 1 = read, 2 = write, 3 = read-write,
     * 4 = subscribe. A device may only *write* to the inbound leaves of its
     * own arena, and may read/subscribe anywhere below it.
     */
    public function acl(Request $request): JsonResponse
    {
        $username = (string) $request->input('username', '');
        $topic = (string) $request->input('topic', '');
        $acc = (int) $request->input('acc', 0);

        if ($this->isHubUsername($username)) {
            return response()->json(['ok' => true]);
        }

        $device = $this->device($username);

        if (! $device) {
            return $this->deny('Perangkat tidak dikenal.');
        }

        $arena = $device->arena;

        if (! $arena->is_active) {
            return $this->deny('Arena sedang nonaktif.');
        }

        $prefix = trim((string) config('nanorobotic.mqtt.topic_prefix', 'arena'), '/');

        // Arena UUID, not the per-event code: codes collide across events.
        $root = "{$prefix}/{$arena->uuid}";

        $allowed = match ($acc) {
            // Read / subscribe: the device's own arena subtree only.
            1, 3, 4 => $topic === $root || str_starts_with($topic, "{$root}/"),
            // Write: only the documented inbound leaves, never wildcards.
            2 => str_starts_with($topic, "{$root}/")
                && in_array(substr($topic, strlen("{$root}/")), ArenaTopics::INBOUND_LEAVES, true),
            default => false,
        };

        if (! $allowed) {
            return $this->deny('Topik tidak diizinkan untuk perangkat ini.');
        }

        $device->forceFill(['last_seen_at' => now()])->saveQuietly();

        return response()->json(['ok' => true]);
    }

    /** The hub's own broker account (subscriber + publisher). */
    private function isHub(string $username, string $password): bool
    {
        if (! $this->isHubUsername($username)) {
            return false;
        }

        $expected = (string) config('nanorobotic.mqtt.password', '');

        return $expected !== '' && hash_equals($expected, $password);
    }

    private function isHubUsername(string $username): bool
    {
        $hub = (string) config('nanorobotic.mqtt.username', '');

        return $hub !== '' && $username === $hub;
    }

    private function device(string $username): ?ArenaDevice
    {
        if ($username === '') {
            return null;
        }

        return ArenaDevice::with('arena')
            ->where('username', $username)
            ->whereNull('revoked_at')
            ->first();
    }

    private function deny(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $message], 403);
    }
}
