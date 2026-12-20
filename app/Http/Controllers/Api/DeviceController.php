<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Team;
use App\Services\Device\DeviceMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * HTTP transport for team robots (ESP32).
 *
 * The device authenticates with a bearer API key (see `EnsureDeviceApiKey`);
 * the team comes from that key, never from the payload. Each endpoint maps to
 * one signal the robot used to publish over MQTT:
 *
 *   GET  /current-run  <- retained `current-run`
 *   POST /start        <- `start`
 *   POST /laps         <- `laps`
 *   POST /finish       <- `finish`
 *   POST /timing       <- `timing`
 *   POST /events       <- `event`
 *   POST /telemetry    <- `telemetry`
 *
 * The response body keeps the shape of the old MQTT `ack` document so device
 * firmware logic (drop the buffer on `accepted`, retry on `retry`) is the same.
 */
class DeviceController extends Controller
{
    public function __construct(private readonly DeviceMessageService $messages) {}

    public function currentRun(Request $request): JsonResponse
    {
        return $this->guard($request, function (Team $team) {
            return response()->json(array_merge(
                ['ok' => true, 'outcome' => 'accepted'],
                $this->messages->currentRunMessage($team),
            ));
        });
    }

    public function start(Request $request): JsonResponse
    {
        return $this->timing($request, 'start');
    }

    public function laps(Request $request): JsonResponse
    {
        return $this->timing($request, 'laps');
    }

    public function finish(Request $request): JsonResponse
    {
        return $this->timing($request, 'finish');
    }

    public function oneShot(Request $request): JsonResponse
    {
        return $this->timing($request, 'timing');
    }

    public function events(Request $request): JsonResponse
    {
        return $this->dispatch($request, fn (Team $team, array $data) => $this->messages->achievementEvent($team, $data));
    }

    public function telemetry(Request $request): JsonResponse
    {
        return $this->dispatch($request, fn (Team $team, array $data) => $this->messages->telemetry($team, $data));
    }

    private function timing(Request $request, string $leaf): JsonResponse
    {
        return $this->dispatch(
            $request,
            fn (Team $team, array $data) => $this->messages->timing($team, $leaf, $data),
        );
    }

    /**
     * Decode the JSON body, then hand it to the service.
     *
     * A body that is present but not valid JSON is a client bug: it is
     * rejected explicitly instead of being treated as an empty payload (which
     * would produce a confusing "field is required" error).
     *
     * @param  callable(Team, array<string, mixed>): array<string, mixed>  $callback
     */
    private function dispatch(Request $request, callable $callback): JsonResponse
    {
        return $this->guard($request, function (Team $team) use ($request, $callback) {
            $data = $this->payload($request);

            if ($data === null) {
                return $this->respond([
                    'ok' => false,
                    'outcome' => 'rejected',
                    'error' => 'Payload bukan JSON yang valid.',
                ]);
            }

            return $this->respond($callback($team, $data));
        });
    }

    /**
     * Run the handler after the per-device rate limiter.
     *
     * The limiter keys on the device, not the IP: several robots may share one
     * hotspot address, and one misbehaving device must not cap the others.
     */
    private function guard(Request $request, callable $callback): JsonResponse
    {
        /** @var Device $device */
        $device = $request->attributes->get('device');

        $key = 'device-api:'.$device->id;
        $limit = max(1, (int) config('nanorobotic.device_rate_limit', 120));

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response()->json([
                'ok' => false,
                'outcome' => 'retry',
                'error' => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.',
            ], 429);
        }

        RateLimiter::hit($key, 60);

        /** @var Team $team */
        $team = $request->attributes->get('team');

        return $callback($team);
    }

    /**
     * @return array<string, mixed>|null Null when the body is not valid JSON.
     */
    private function payload(Request $request): ?array
    {
        $content = trim((string) $request->getContent());

        if ($content === '') {
            return [];
        }

        $data = json_decode($content, true, 16);

        return str_starts_with($content, '{') && is_array($data) ? $data : null;
    }

    /**
     * Map the ack document to an HTTP status:
     * accepted/ignored = 200, rejected = 422, retry = 409.
     *
     * @param  array<string, mixed>  $ack
     */
    private function respond(array $ack): JsonResponse
    {
        $status = match ($ack['outcome'] ?? 'accepted') {
            'accepted', 'ignored' => 200,
            'retry' => 409,
            default => 422,
        };

        return response()->json($ack, $status);
    }
}
