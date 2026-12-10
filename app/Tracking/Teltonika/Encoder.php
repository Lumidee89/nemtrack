<?php

namespace App\Tracking\Teltonika;

/**
 * Builds device-side frames (IMEI login and Codec 8 / 8 Extended AVL packets).
 * Used by the tracker simulator and the tests; the server only decodes.
 */
final class Encoder
{
    public static function imei(string $imei): string
    {
        return pack('n', strlen($imei)).$imei;
    }

    /**
     * @param  list<array{timestamp_ms:int, latitude:float, longitude:float, altitude?:int, angle?:int,
     *     satellites?:int, speed?:int, priority?:int, event_io_id?:int, io?:list<array{0:int,1:int,2:int}>}>  $records
     *     io entries are [id, size in bytes (1, 2, 4 or 8), value]
     */
    public static function packet(array $records, int $codec = Codec::CODEC_8): string
    {
        if (! in_array($codec, [Codec::CODEC_8, Codec::CODEC_8_EXTENDED], true)) {
            throw new ProtocolException('The encoder supports Codec 8 and Codec 8 Extended.');
        }

        $extended = $codec === Codec::CODEC_8_EXTENDED;
        $count = fn (int $n) => $extended ? pack('n', $n) : chr($n);

        $data = chr($codec).chr(count($records));
        foreach ($records as $record) {
            $io = $record['io'] ?? [];
            $data .= pack('J', $record['timestamp_ms'])
                .chr($record['priority'] ?? 0)
                .pack('N', self::signed32((int) round($record['longitude'] * 10_000_000)))
                .pack('N', self::signed32((int) round($record['latitude'] * 10_000_000)))
                .pack('n', ($record['altitude'] ?? 0) & 0xFFFF)
                .pack('n', $record['angle'] ?? 0)
                .chr($record['satellites'] ?? 0)
                .pack('n', $record['speed'] ?? 0)
                .$count($record['event_io_id'] ?? 0)
                .$count(count($io));

            foreach ([1 => 'C', 2 => 'n', 4 => 'N', 8 => 'J'] as $size => $format) {
                $group = array_values(array_filter($io, fn (array $element) => $element[1] === $size));
                $data .= $count(count($group));
                foreach ($group as [$id, , $value]) {
                    $data .= $count($id).pack($format, $value);
                }
            }

            if ($extended) {
                $data .= pack('n', 0); // no variable-length elements
            }
        }
        $data .= chr(count($records));

        return "\0\0\0\0".pack('N', strlen($data)).$data.pack('N', Crc16::compute($data));
    }

    private static function signed32(int $value): int
    {
        return $value < 0 ? $value + 0x100000000 : $value;
    }
}
