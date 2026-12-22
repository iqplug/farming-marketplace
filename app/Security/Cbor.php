<?php

namespace IqpBox\Security;

/** v15.13 The small part of CBOR (RFC 8949) that passkeys use: integers, byte and text strings, arrays, maps, true/false/null. */
final class Cbor
{
    /** Decode one item from $bin starting at $pos; $pos moves past it. */
    public static function decode(string $bin, int &$pos = 0): mixed
    {
        if ($pos >= strlen($bin)) throw new \DomainException('Passkey data ended too early.');
        $b = ord($bin[$pos++]);
        $major = $b >> 5; $info = $b & 0x1f;
        if ($major === 7) {
            return match ($info) { 20 => false, 21 => true, 22, 23 => null, default => throw new \DomainException('Unsupported passkey data.') };
        }
        $len = self::arg($bin, $pos, $info);
        switch ($major) {
            case 0: return $len;
            case 1: return -1 - $len;
            case 2: case 3:
                if ($pos + $len > strlen($bin)) throw new \DomainException('Passkey data ended too early.');
                $s = substr($bin, $pos, $len); $pos += $len; return $s;
            case 4:
                $a = []; for ($i = 0; $i < $len; $i++) $a[] = self::decode($bin, $pos); return $a;
            case 5:
                $m = []; for ($i = 0; $i < $len; $i++) { $k = self::decode($bin, $pos); $m[is_int($k) ? $k : (string)$k] = self::decode($bin, $pos); } return $m;
            case 6:
                return self::decode($bin, $pos);   // a tag: keep the value
        }
        throw new \DomainException('Unsupported passkey data.');
    }

    private static function arg(string $bin, int &$pos, int $info): int
    {
        if ($info < 24) return $info;
        $n = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new \DomainException('Unsupported passkey data.') };
        if ($pos + $n > strlen($bin)) throw new \DomainException('Passkey data ended too early.');
        $v = 0; for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($bin[$pos + $i]);
        $pos += $n; return $v;
    }
}
