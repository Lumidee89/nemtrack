<?php

namespace App\Tracking\Teltonika;

/**
 * Teltonika TCP data-sending protocol (Codec 8, Codec 8 Extended and Codec 16).
 *
 * Session: the device sends its IMEI (2-byte length + ASCII digits) and the server
 * answers 0x01 to accept or 0x00 to reject. The device then sends AVL packets:
 *
 *   00000000 | data length (4) | codec (1) | count (1) | records... | count (1) | CRC-16 (4)
 *
 * and the server answers with the number of records it accepted (4 bytes, big endian).
 * If that number is wrong or missing, the device keeps the records and sends them again.
 *
 * @see https://wiki.teltonika-gps.com/view/Codec
 */
final class Codec
{
    public const CODEC_8 = 0x08;
    public const CODEC_8_EXTENDED = 0x8E;
    public const CODEC_16 = 0x10;

    public const ACCEPT = "\x01";
    public const REJECT = "\x00";

    /**
     * Take the IMEI frame off the front of the buffer.
     *
     * @return string|null the IMEI, or null while more bytes are needed
     */
    public static function readImei(string &$buffer): ?string
    {
        if (strlen($buffer) < 2) {
            return null;
        }

        $length = unpack('n', $buffer)[1];
        if ($length < 8 || $length > 17) {
            throw new ProtocolException("Invalid IMEI length {$length}.");
        }
        if (strlen($buffer) < 2 + $length) {
            return null;
        }

        $imei = substr($buffer, 2, $length);
        if (! ctype_digit($imei)) {
            throw new ProtocolException('IMEI is not numeric.');
        }
        $buffer = (string) substr($buffer, 2 + $length);

        return $imei;
    }

    /**
     * Take one complete AVL packet off the front of the buffer.
     *
     * @return string|null the packet, or null while more bytes are needed
     */
    public static function readPacket(string &$buffer, int $maxDataLength = 16384): ?string
    {
        if (strlen($buffer) < 8) {
            return null;
        }
        if (substr($buffer, 0, 4) !== "\0\0\0\0") {
            throw new ProtocolException('AVL packet has no zero preamble.');
        }

        $dataLength = unpack('N', $buffer, 4)[1];
        if ($dataLength < 3 || $dataLength > $maxDataLength) {
            throw new ProtocolException("AVL data length {$dataLength} is out of range.");
        }

        $packetLength = 8 + $dataLength + 4;
        if (strlen($buffer) < $packetLength) {
            return null;
        }

        $packet = substr($buffer, 0, $packetLength);
        $buffer = (string) substr($buffer, $packetLength);

        return $packet;
    }

    /**
     * Decode a complete AVL packet. Throws on a CRC mismatch or a malformed body.
     *
     * @return list<AvlRecord>
     */
    public static function decode(string $packet): array
    {
        $dataLength = unpack('N', $packet, 4)[1];
        if (strlen($packet) !== 8 + $dataLength + 4) {
            throw new ProtocolException('AVL packet length does not match its header.');
        }

        $data = substr($packet, 8, $dataLength);
        $crc = unpack('N', $packet, 8 + $dataLength)[1];
        if (Crc16::compute($data) !== ($crc & 0xFFFF)) {
            throw new ProtocolException('AVL packet failed its CRC check.');
        }

        $reader = new ByteReader($data);
        $codec = $reader->u8();
        if (! in_array($codec, [self::CODEC_8, self::CODEC_8_EXTENDED, self::CODEC_16], true)) {
            throw new ProtocolException(sprintf('Unsupported codec 0x%02X.', $codec));
        }

        $count = $reader->u8();
        $records = [];
        for ($i = 0; $i < $count; $i++) {
            $records[] = self::decodeRecord($reader, $codec);
        }

        if ($reader->u8() !== $count) {
            throw new ProtocolException('AVL record counts do not match.');
        }
        if (! $reader->atEnd()) {
            throw new ProtocolException('AVL packet has trailing bytes.');
        }

        return $records;
    }

    /** The server's reply after storing a packet. */
    public static function acknowledge(int $acceptedRecords): string
    {
        return pack('N', $acceptedRecords);
    }

    private static function decodeRecord(ByteReader $reader, int $codec): AvlRecord
    {
        $timestamp = $reader->u64();
        $priority = $reader->u8();
        $longitude = $reader->i32() / 10_000_000;
        $latitude = $reader->i32() / 10_000_000;
        $altitude = $reader->i16();
        $angle = $reader->u16();
        $satellites = $reader->u8();
        $speed = $reader->u16();

        $extended = $codec === self::CODEC_8_EXTENDED;
        $wideIds = $extended || $codec === self::CODEC_16;

        $eventIoId = $wideIds ? $reader->u16() : $reader->u8();
        if ($codec === self::CODEC_16) {
            $reader->u8(); // generation type
        }
        $extended ? $reader->u16() : $reader->u8(); // total I/O count (redundant)

        $io = [];
        foreach ([1, 2, 4, 8] as $size) {
            $elements = $extended ? $reader->u16() : $reader->u8();
            for ($i = 0; $i < $elements; $i++) {
                $id = $wideIds ? $reader->u16() : $reader->u8();
                $io[$id] = match ($size) {
                    1 => $reader->u8(),
                    2 => $reader->u16(),
                    4 => $reader->u32(),
                    8 => $reader->u64(),
                };
            }
        }

        if ($extended) {
            $elements = $reader->u16();
            for ($i = 0; $i < $elements; $i++) {
                $id = $reader->u16();
                $io[$id] = bin2hex($reader->bytes($reader->u16()));
            }
        }

        return new AvlRecord($timestamp, $priority, $longitude, $latitude, $altitude, $angle, $satellites, $speed, $eventIoId, $io);
    }
}
