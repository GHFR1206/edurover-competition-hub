<?php

use App\Http\Controllers\Api\MqttAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Broker API
|--------------------------------------------------------------------------
| Machine-to-machine only. The Mosquitto broker calls these endpoints through
| the mosquitto-go-auth plugin to authenticate ESP32 timing devices and to
| authorise their topics. Nothing here is used by a browser.
|
| Timing data itself never travels over HTTP -- devices publish it to the
| broker. Every broker request arrives from the same IP, so per-IP throttling
| would cap the whole event; `mqtt.broker` restricts the endpoints to the
| broker's address instead (set `MQTT_AUTH_ALLOWED_IPS` when exposed).
*/

Route::middleware('mqtt.broker')->prefix('mqtt')->group(function () {
    Route::post('/auth', [MqttAuthController::class, 'authenticate']);
    Route::post('/superuser', [MqttAuthController::class, 'superuser']);
    Route::post('/acl', [MqttAuthController::class, 'acl']);
});
