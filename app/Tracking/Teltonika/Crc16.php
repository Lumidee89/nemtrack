<?php

namespace App\Tracking\Teltonika;

/**
 * CRC-16/IBM (also called CRC-16/ARC): polynomial 0xA001 (reflected 0x8005),
 * initial value 0. Teltonika uses it for the data part of every AVL packet.
 */
final class Crc16
{
    public static function compute(string $bytes): int
    {
        $crc = 0;
        $length = strlen($bytes);

        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($bytes[$i]);
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 1) ? (($crc >> 1) ^ 0xA001) : ($crc >> 1);
            }
        }

        return $crc & 0xFFFF;
    }
}
