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
    | MQTT broker (arena devices)
    |--------------------------------------------------------------------------
    | ESP32 timing devices talk to the site over MQTT only -- there is no HTTP
    | API for devices. The broker authenticates every client through
    | `/api/mqtt/auth`, backed by the `arena_devices` table, so a key can be
    | issued or revoked per arena from the web UI.
    |
    | `enabled` gates the web subscriber. When it is off (default in tests)
    | nothing connects to the broker, but `MqttMessageHandler` can still be
    | called directly.
    */
    'mqtt' => [
        'enabled' => (bool) env('MQTT_ENABLED', false),

        'host' => env('MQTT_HOST', 'mqtt'),

        'port' => (int) env('MQTT_PORT', 1883),

        'client_id' => env('MQTT_CLIENT_ID', 'nanorobotic-hub'),

        /*
        | Broker account used by the hub itself (subscriber + publisher). It is
        | the only identity allowed to read every arena; devices get their own
        | per-arena credential from the web UI.
        */
        'username' => env('MQTT_USERNAME', 'hub'),
        'password' => env('MQTT_PASSWORD', ''),

        /*
        | Brute-force guard for `/api/mqtt/auth`. The broker sends every request
        | from one IP, so the limiter keys on IP + username: a single bad
        | device is throttled without capping the whole event.
        */
        'auth_rate_limit' => (int) env('MQTT_AUTH_RATE_LIMIT', 60),

        /*
        | Topic namespace. A device may only publish below
        | `arena/{arena-uuid}/...` and read `arena/{arena-uuid}/#`, so the
        | prefix plus the UUID is the isolation boundary.
        */
        'topic_prefix' => env('MQTT_TOPIC_PREFIX', 'arena'),

        'qos' => 1,

        /*
        | Long-running subscriber resilience: reconnect backoff.
        */
        'reconnect_seconds' => (int) env('MQTT_RECONNECT_SECONDS', 5),

        'keepalive_seconds' => (int) env('MQTT_KEEPALIVE_SECONDS', 30),

        /*
        | A publish happens inside a web request (run status change), so a
        | broker outage must fail fast instead of delaying the operator.
        */
        'publish_timeout' => (float) env('MQTT_PUBLISH_TIMEOUT', 1.0),

        /*
        | Address and port an ESP32 should use. Shown on the arena device page
        | so the operator can copy the exact settings into the sketch.
        */
        'public_host' => env('MQTT_PUBLIC_HOST', 'localhost'),
        'public_port' => (int) env('MQTT_PUBLIC_PORT', env('MQTT_TCP_PORT', 1883)),

        /** Addresses allowed to call `/api/mqtt/*` (the broker's IP by default). */
        'auth_allowed_ips' => array_values(array_filter(
            array_map('trim', explode(',', (string) env('MQTT_AUTH_ALLOWED_IPS', ''))),
        )),
    ],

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
