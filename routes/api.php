<?php

use App\Http\Controllers\Api\ArenaDeviceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Device API
|--------------------------------------------------------------------------
| Machine-to-machine only: ESP32 timing devices talk to the site over HTTP
| with a bearer API key. Nothing here is used by a browser.
|
| The API key resolves to exactly one arena, so a device can only ever report
| for its own arena -- the payload never names an arena. Every response body
| keeps the shape of the old MQTT `ack` document (`ok`, `outcome`, `error`).
|
| Rate limiting is per device (see `ArenaDeviceController`), not per IP:
| several robots may share one hotspot address.
*/

Route::middleware('device.key')->prefix('v1/arena')->group(function () {
    Route::get('/current-run', [ArenaDeviceController::class, 'currentRun']);
    Route::post('/start', [ArenaDeviceController::class, 'start']);
    Route::post('/laps', [ArenaDeviceController::class, 'laps']);
    Route::post('/finish', [ArenaDeviceController::class, 'finish']);
    Route::post('/timing', [ArenaDeviceController::class, 'oneShot']);
    Route::post('/events', [ArenaDeviceController::class, 'events']);
    Route::post('/telemetry', [ArenaDeviceController::class, 'telemetry']);
});
