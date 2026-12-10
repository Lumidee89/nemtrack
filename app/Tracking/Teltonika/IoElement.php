<?php

namespace App\Tracking\Teltonika;

/**
 * FMB-series I/O element ids used by NEMTRACK (FMB920 parameter list).
 */
final class IoElement
{
    public const DIGITAL_INPUT_1 = 1;
    public const TOTAL_ODOMETER = 16;      // metres
    public const GSM_SIGNAL = 21;          // 0-5
    public const SPEED = 24;               // km/h
    public const EXTERNAL_VOLTAGE = 66;    // mV
    public const BATTERY_VOLTAGE = 67;     // mV
    public const BATTERY_LEVEL = 113;      // %
    public const IGNITION = 239;           // 0/1
    public const MOVEMENT = 240;           // 0/1

    // Event elements (sent as the record's event id when the scenario fires).
    public const TOWING = 246;             // 1 = towing started
    public const CRASH = 247;              // >0 = crash detected / crash trace
    public const JAMMING = 249;            // 1 = GSM jamming started
    public const UNPLUG = 252;             // 1 = external power disconnected
    public const OVER_SPEEDING = 255;      // value = speed at event
    public const GNSS_JAMMING = 318;       // 2 = critical
}
