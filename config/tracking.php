<?php

return [

    /*
    | TCP listener for Teltonika trackers (FMB920 and other FMB devices).
    | Configure the device's GPRS server to this host's public address and port.
    */
    'teltonika' => [
        'host' => env('TELTONIKA_HOST', '0.0.0.0'),
        'port' => (int) env('TELTONIKA_PORT', 5027),
        'max_connections' => (int) env('TELTONIKA_MAX_CONNECTIONS', 500),
        // Close a connection that sends nothing for this many seconds.
        'idle_timeout' => (int) env('TELTONIKA_IDLE_TIMEOUT', 600),
        // Largest AVL data section accepted, in bytes.
        'max_packet_bytes' => 16384,
    ],

    // A vehicle with no data for this many minutes is shown as offline.
    'offline_after_minutes' => (int) env('TRACKING_OFFLINE_AFTER_MINUTES', 15),

    // Repeated alerts of the same type for one vehicle within this window are merged.
    'alert_cooldown_minutes' => [
        'default' => 2,
        'overspeed' => 10,
    ],

];
