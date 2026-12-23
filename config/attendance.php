<?php

/*
| Attendance verification and behaviour analysis settings.
*/

return [

    // Session creation
    'radius_options' => [50, 100, 150],         // metres
    'default_radius' => 100,
    'qr_refresh_options' => [15, 30, 60],       // seconds
    'qr_rotate_early_seconds' => 2,             // issue the next QR code shortly before the current one expires

    // A timetabled class can be started from this many minutes before its start time until it ends.
    'start_early_minutes' => 15,

    // Shows the "open student check-in link" on the lecturer's QR page (testing only).
    'show_test_links' => env('SHOW_TEST_LINKS', false),

    // Location check: distance - min(reported accuracy, accuracy_tolerance_max) <= radius
    'location' => [
        'accuracy_tolerance_max' => 50,         // metres
        'warn_capture_accuracy' => 100,         // warn when a saved venue location is less precise than this
    ],

    // Seconds a student has to submit after scanning the QR code.
    'scan_ticket_seconds' => 120,

    // Behaviour analysis: each triggered rule adds risk points; a check-in is flagged
    // for lecturer review when its total reaches flag_threshold.
    'behaviour' => [
        'flag_threshold' => 1,

        'rules' => [
            // Same browser/device identifier used by more than one account in the same session.
            'device_reuse' => [
                'enabled' => true,
                'points' => 50,
            ],

            // Disabled: on campus Wi-Fi many students share one public IP address.
            // The IP address is still stored as evidence.
            'ip_reuse' => [
                'enabled' => false,
                'points' => 20,
                'min_students' => 2,
            ],

            // Earlier flagged check-ins (not marked normal). Context only: added to a check-in
            // that another indicator flagged, raising its severity; never flags on its own.
            'repeat_flagged' => [
                'enabled' => true,
                'points' => 30,
                'min_previous' => 2,
                'lookback_days' => 120,
            ],

            // Disabled: a new identifier has many innocent causes (new phone, cleared browser
            // data, private browsing). Used as an ML feature instead.
            'new_device' => [
                'enabled' => false,
                'points' => 25,
                'min_history' => 3,
                'lookback_days' => 120,
            ],

            // Checking in within the last minutes of class, repeatedly.
            'late_checkin_pattern' => [
                'enabled' => true,
                'points' => 20,
                'late_window_minutes' => 10,
                'min_previous' => 2,
                'lookback_days' => 120,
            ],

            // Isolation Forest anomaly score from the ML service (ml-service/).
            // An additional indicator alongside the rules above.
            'ml_anomaly' => [
                'enabled' => env('ML_ENABLED', true),
                'points' => 20,
            ],
        ],
    ],

    'ml' => [
        'url' => env('ML_SERVICE_URL', 'http://127.0.0.1:5001'),
        'timeout_seconds' => 3,
    ],

    // Email is never sent to these demo domains (in-app notifications still work).
    'mail' => [
        'skip_domains' => ['demo.test', 'example.com'],
    ],

    // Minimum attendance required in each class (%).
    'minimum_attendance_rate' => 80,

    // A flagged check-in not reviewed within this time is auto-resolved and stays counted as present.
    'review' => [
        'auto_resolve_hours' => 24,
    ],

];
