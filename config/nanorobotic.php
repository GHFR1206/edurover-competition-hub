<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Organiser contact details
    |--------------------------------------------------------------------------
    | Shown in the public footer so participants can reach the committee.
    | Override per deployment with ORGANIZER_* environment variables.
    */
    'organizer' => [
        'name' => env('ORGANIZER_NAME', 'NanoRobotic Indonesia'),
        'email' => env('ORGANIZER_EMAIL', 'nano.idrobotic@gmail.com'),
        'phone' => env('ORGANIZER_PHONE', '087790005689'),
        'whatsapp' => env('ORGANIZER_WHATSAPP', '087790005689'),
        'address' => env('ORGANIZER_ADDRESS', 'Jl. Permata Cimanggu No.3 Blok A, RT.008/RW.007, Kedungbadak, Tanah Sareal, Kota Bogor, Jawa Barat 16164'),
        'hours' => env('ORGANIZER_HOURS', 'Senin–Jumat, 09.00–17.00 WIB'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Team device API (HTTP)
    |--------------------------------------------------------------------------
    | A team's ESP32 robot talks to the site over HTTPS with a bearer API key.
    | The key resolves to exactly one team (see `devices`), so a robot can only
    | report for its own runs; keys are issued and revoked from the web UI.
    |
    | `device_rate_limit` caps requests per device per minute. It is keyed on
    | the device, not the IP: several robots may share one hotspot address, so
    | a per-IP cap would throttle the whole event.
    */
    'device_rate_limit' => (int) env('DEVICE_API_RATE_LIMIT', 120),

    /*
    | Base URL printed on the "Perangkat Tim" page for the ESP32 sketch.
    | Defaults to the app URL so a deployment does not have to set it twice.
    */
    'device_api_url' => env('DEVICE_API_URL') ?: env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Telemetry (supporting data only)
    |--------------------------------------------------------------------------
    | When disabled (default), `arena/{uuid}/telemetry` is acknowledged but
    | nothing is stored. Telemetry never contributes to official scores.
    */
    'telemetry_enabled' => (bool) env('FEATURE_TELEMETRY', false),

    /*
    |--------------------------------------------------------------------------
    | Results visibility
    |--------------------------------------------------------------------------
    */
    'public_results_require_publication' => true,
];
