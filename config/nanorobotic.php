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
        'email' => env('ORGANIZER_EMAIL', 'halo@nanorobotic.id'),
        'phone' => env('ORGANIZER_PHONE', '+62 812-3456-7890'),
        'whatsapp' => env('ORGANIZER_WHATSAPP', '+62 812-3456-7890'),
        'address' => env('ORGANIZER_ADDRESS', 'Gedung Inovasi Robotika, Jl. Pendidikan No. 21, Jakarta'),
        'hours' => env('ORGANIZER_HOURS', 'Senin–Jumat, 09.00–17.00 WIB'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telemetry ingestion
    |--------------------------------------------------------------------------
    | When disabled (default), the EduRover telemetry endpoint rejects all
    | ingest attempts. Telemetry never contributes to official scores.
    */
    'telemetry_enabled' => (bool) env('FEATURE_TELEMETRY', false),

    /*
    |--------------------------------------------------------------------------
    | Results visibility
    |--------------------------------------------------------------------------
    */
    'public_results_require_publication' => true,
];
