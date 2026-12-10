<?php

namespace App\Tracking\Teltonika;

use Carbon\CarbonImmutable;

/**
 * One AVL record: a GPS fix plus the I/O elements the device attached to it.
 */
final class AvlRecord
{
    /**
     * @param  array<int, int|string>  $io  I/O element id => value. Fixed-size values are
     *                                       integers; Codec 8 Extended variable-length values are hex strings.
     */
    public function __construct(
        public readonly int $timestampMs,
        public readonly int $priority,
        public readonly float $longitude,
        public readonly float $latitude,
        public readonly int $altitude,
        public readonly int $angle,
        public readonly int $satellites,
        public readonly int $speed,
        public readonly int $eventIoId,
        public readonly array $io,
    ) {
    }

    public function recordedAt(): CarbonImmutable
    {
        // In the application's timezone, like now(), so stored times compare correctly.
        return CarbonImmutable::createFromTimestampMs($this->timestampMs, date_default_timezone_get());
    }

    /** The device reports 0,0 when it has never had a GPS fix. */
    public function hasPosition(): bool
    {
        return ! ($this->latitude == 0.0 && $this->longitude == 0.0);
    }

    public function io(int $id): int|string|null
    {
        return $this->io[$id] ?? null;
    }
}
