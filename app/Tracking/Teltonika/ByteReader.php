<?php

namespace App\Tracking\Teltonika;

/** Big-endian cursor over a binary string that refuses to read past the end. */
final class ByteReader
{
    private int $offset = 0;

    private readonly int $length;

    public function __construct(private readonly string $bytes)
    {
        $this->length = strlen($bytes);
    }

    public function u8(): int
    {
        return ord($this->bytes(1));
    }

    public function u16(): int
    {
        return unpack('n', $this->bytes(2))[1];
    }

    public function i16(): int
    {
        $value = $this->u16();

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    public function u32(): int
    {
        return unpack('N', $this->bytes(4))[1];
    }

    public function i32(): int
    {
        $value = $this->u32();

        return $value >= 0x80000000 ? $value - 0x100000000 : $value;
    }

    public function u64(): int
    {
        return unpack('J', $this->bytes(8))[1];
    }

    public function bytes(int $count): string
    {
        if ($count < 0 || $this->offset + $count > $this->length) {
            throw new ProtocolException('AVL packet ended unexpectedly.');
        }

        $chunk = substr($this->bytes, $this->offset, $count);
        $this->offset += $count;

        return $chunk;
    }

    public function atEnd(): bool
    {
        return $this->offset === $this->length;
    }
}
