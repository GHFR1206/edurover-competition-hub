<?php

use App\Http\Controllers\Api\DeviceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Device API
|--------------------------------------------------------------------------
| Machine-to-machine only: a team's ESP32 robot talks to the site over HTTP
| with a bearer API key. Nothing here is used by a browser.
|
| The API key resolves to exactly one team, so a robot can only ever report
| for its own runs -- the payload never names a team or an arena. Every
| response body keeps the shape of the old MQTT `ack` document (`ok`,
| `outcome`, `error`).
|
| Rate limiting is per device (see `DeviceController`), not per IP: several
| robots may share one hotspot address.
*/

Route::middleware('device.key')->prefix('v1/device')->group(function () {
    Route::get('/current-run', [DeviceController::class, 'currentRun']);
    Route::post('/start', [DeviceController::class, 'start']);
    Route::post('/laps', [DeviceController::class, 'laps']);
    Route::post('/finish', [DeviceController::class, 'finish']);
    Route::post('/timing', [DeviceController::class, 'oneShot']);
    Route::post('/events', [DeviceController::class, 'events']);
    Route::post('/telemetry', [DeviceController::class, 'telemetry']);
});
