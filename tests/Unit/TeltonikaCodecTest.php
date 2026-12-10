<?php

namespace Tests\Unit;

use App\Tracking\Teltonika\Codec;
use App\Tracking\Teltonika\Encoder;
use App\Tracking\Teltonika\ProtocolException;
use PHPUnit\Framework\TestCase;

class TeltonikaCodecTest extends TestCase
{
    /** Codec 8 example 1 from the Teltonika protocol documentation. */
    private const SAMPLE = '000000000000003608010000016B40D8EA30010000000000000000000000000000000105021503010101425E0F01F10000601A014E0000000000000000010000C7CF';

    public function test_it_reads_the_imei_login_frame(): void
    {
        $buffer = hex2bin('000F333536333037303432343431303133').'rest';

        $this->assertSame('356307042441013', Codec::readImei($buffer));
        $this->assertSame('rest', $buffer);
    }

    public function test_it_waits_for_a_complete_imei_and_rejects_garbage(): void
    {
        $partial = hex2bin('000F3335');
        $this->assertNull(Codec::readImei($partial));

        $this->expectException(ProtocolException::class);
        $garbage = "\x00\x0FABCDEFGHIJKLMNO";
        Codec::readImei($garbage);
    }

    public function test_it_decodes_the_documented_codec_8_sample(): void
    {
        $buffer = hex2bin(self::SAMPLE);
        $records = Codec::decode(Codec::readPacket($buffer));

        $this->assertSame('', $buffer);
        $this->assertCount(1, $records);
        $record = $records[0];
        $this->assertSame(1560161086000, $record->timestampMs);
        $this->assertSame(1, $record->priority);
        $this->assertFalse($record->hasPosition());
        $this->assertSame(1, $record->eventIoId);
        $this->assertSame([21 => 3, 1 => 1, 66 => 24079, 241 => 24602, 78 => 0], $record->io);
    }

    public function test_it_frames_packets_split_across_reads_and_joined_together(): void
    {
        $packet = hex2bin(self::SAMPLE);
        $buffer = substr($packet, 0, 20);
        $this->assertNull(Codec::readPacket($buffer));

        $buffer .= substr($packet, 20).$packet;
        $this->assertSame($packet, Codec::readPacket($buffer));
        $this->assertSame($packet, Codec::readPacket($buffer));
        $this->assertNull(Codec::readPacket($buffer));
    }

    public function test_it_round_trips_codec_8_extended_with_negative_coordinates(): void
    {
        $packet = Encoder::packet([
            ['timestamp_ms' => 1765380000000, 'latitude' => -33.8688197, 'longitude' => -70.6692655, 'altitude' => -12,
                'angle' => 270, 'satellites' => 9, 'speed' => 64, 'event_io_id' => 247, 'io' => [[247, 1, 1], [16, 4, 987654], [300, 2, 5]]],
            ['timestamp_ms' => 1765380001000, 'latitude' => 6.5243793, 'longitude' => 3.3792057, 'io' => []],
        ], Codec::CODEC_8_EXTENDED);

        $records = Codec::decode($packet);

        $this->assertCount(2, $records);
        $this->assertEqualsWithDelta(-33.8688197, $records[0]->latitude, 1e-7);
        $this->assertEqualsWithDelta(-70.6692655, $records[0]->longitude, 1e-7);
        $this->assertSame(-12, $records[0]->altitude);
        $this->assertSame(270, $records[0]->angle);
        $this->assertSame(64, $records[0]->speed);
        $this->assertSame(247, $records[0]->eventIoId);
        $this->assertSame([247 => 1, 300 => 5, 16 => 987654], $records[0]->io);
        $this->assertTrue($records[1]->hasPosition());
    }

    public function test_it_rejects_a_corrupted_packet(): void
    {
        $packet = hex2bin(self::SAMPLE);
        $packet[20] = "\x7F";

        $this->expectException(ProtocolException::class);
        $this->expectExceptionMessage('CRC');
        Codec::decode($packet);
    }

    public function test_it_rejects_oversized_or_unframed_data(): void
    {
        $oversized = "\0\0\0\0".pack('N', 900000);
        try {
            Codec::readPacket($oversized);
            $this->fail('Oversized packet was accepted.');
        } catch (ProtocolException) {
        }

        $this->expectException(ProtocolException::class);
        $unframed = 'GET / HTTP/1.1';
        Codec::readPacket($unframed);
    }

    public function test_acknowledgement_is_a_four_byte_record_count(): void
    {
        $this->assertSame("\x00\x00\x00\x03", Codec::acknowledge(3));
    }
}
