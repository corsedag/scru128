<?php

declare(strict_types=1);

namespace Corsedag\Scru128;

use InvalidArgumentException;
use Stringable;

/**
 * Immutable SCRU128 identifier value object.
 *
 * Holds the four bit-fields that compose a 128-bit SCRU128 ID and handles
 * encoding/decoding to the 25-character Base36 canonical string form.
 */
final class Scru128Id implements Stringable
{
    public const MAX_TIMESTAMP  = 0xFFFFFFFFFFFF; // 2^48 - 1
    public const MAX_COUNTER_HI = 0xFFFFFF;       // 2^24 - 1
    public const MAX_COUNTER_LO = 0xFFFFFF;       // 2^24 - 1
    public const MAX_ENTROPY    = 0xFFFFFFFF;      // 2^32 - 1

    /** Maximum valid encoded string — corresponds to 2^128 - 1 (all 0xFF bytes). */
    public const MAX_STRING = 'f5lxx1zz5pnorynqglhzmsp33';

    public function __construct(
        public readonly int $timestamp,
        public readonly int $counterHi,
        public readonly int $counterLo,
        public readonly int $entropy,
    ) {
        if ($timestamp < 0 || $timestamp > self::MAX_TIMESTAMP) {
            throw new InvalidArgumentException("timestamp out of range: {$timestamp}");
        }
        if ($counterHi < 0 || $counterHi > self::MAX_COUNTER_HI) {
            throw new InvalidArgumentException("counter_hi out of range: {$counterHi}");
        }
        if ($counterLo < 0 || $counterLo > self::MAX_COUNTER_LO) {
            throw new InvalidArgumentException("counter_lo out of range: {$counterLo}");
        }
        if ($entropy < 0 || $entropy > self::MAX_ENTROPY) {
            throw new InvalidArgumentException("entropy out of range: {$entropy}");
        }
    }

    /**
     * Builds an ID stamped with a specific timestamp and cryptographically
     * random counter and entropy fields.
     *
     * Intended for backfilling historical records: the resulting IDs sort
     * chronologically by their embedded timestamp. Because the counter fields
     * are random rather than sequential, IDs sharing the same millisecond are
     * unique but have no guaranteed relative order among themselves.
     *
     * @param int $timestamp Unix time in milliseconds (0 .. 2^48 - 1).
     */
    public static function fromTimestamp(int $timestamp): self
    {
        $r = random_bytes(10);

        $counterHi = (ord($r[0]) << 16) | (ord($r[1]) << 8) | ord($r[2]);
        $counterLo = (ord($r[3]) << 16) | (ord($r[4]) << 8) | ord($r[5]);
        $entropy   = (ord($r[6]) << 24) | (ord($r[7]) << 16) | (ord($r[8]) << 8) | ord($r[9]);

        return new self($timestamp, $counterHi, $counterLo, $entropy);
    }

    /**
     * Decodes a 25-character Base36 string into a Scru128Id.
     *
     * Case-insensitive. Rejects strings of wrong length, invalid characters,
     * or values exceeding 128 bits.
     */
    public static function fromString(string $s): self
    {
        if (strlen($s) !== 25) {
            throw new InvalidArgumentException(
                'Invalid SCRU128 string length: expected 25, got ' . strlen($s)
            );
        }

        $s = strtolower($s);

        if (!preg_match('/^[0-9a-z]{25}$/', $s)) {
            throw new InvalidArgumentException("Invalid characters in SCRU128 string: {$s}");
        }

        // Reject values that exceed 2^128 - 1.
        if (strcmp($s, self::MAX_STRING) > 0) {
            throw new InvalidArgumentException("SCRU128 string exceeds 128-bit range: {$s}");
        }

        // Decode the 128-bit integer and split into fields.
        $n = gmp_init($s, 36);

        $pow32 = gmp_init('4294967296');    // 2^32
        $pow24 = gmp_init('16777216');      // 2^24

        $entropy   = gmp_intval(gmp_mod($n, $pow32));
        $n         = gmp_div_q($n, $pow32);
        $counterLo = gmp_intval(gmp_mod($n, $pow24));
        $n         = gmp_div_q($n, $pow24);
        $counterHi = gmp_intval(gmp_mod($n, $pow24));
        $n         = gmp_div_q($n, $pow24);
        $timestamp = gmp_intval($n);

        return new self($timestamp, $counterHi, $counterLo, $entropy);
    }

    /**
     * Encodes this ID as a 25-character lowercase Base36 string.
     *
     * Builds the 128-bit integer value:
     *   timestamp * 2^80 + counter_hi * 2^56 + counter_lo * 2^32 + entropy
     * then converts to Base36 with leading-zero padding to exactly 25 digits.
     */
    public function encode(): string
    {
        $pow24 = gmp_init('16777216');   // 2^24
        $pow32 = gmp_init('4294967296'); // 2^32

        $n = gmp_init($this->timestamp);
        $n = gmp_add(gmp_mul($n, $pow24), gmp_init($this->counterHi));
        $n = gmp_add(gmp_mul($n, $pow24), gmp_init($this->counterLo));
        $n = gmp_add(gmp_mul($n, $pow32), gmp_init($this->entropy));

        return str_pad(gmp_strval($n, 36), 25, '0', STR_PAD_LEFT);
    }

    public function __toString(): string
    {
        return $this->encode();
    }

    /**
     * Compares this ID to another.
     *
     * Returns negative, zero, or positive (same semantics as spaceship operator).
     * Field-by-field comparison is equivalent to 128-bit integer comparison
     * because fields are laid out most-significant-first.
     */
    public function compareTo(self $other): int
    {
        if ($this->timestamp !== $other->timestamp) {
            return $this->timestamp <=> $other->timestamp;
        }
        if ($this->counterHi !== $other->counterHi) {
            return $this->counterHi <=> $other->counterHi;
        }
        if ($this->counterLo !== $other->counterLo) {
            return $this->counterLo <=> $other->counterLo;
        }
        return $this->entropy <=> $other->entropy;
    }

    public function equals(self $other): bool
    {
        return $this->timestamp  === $other->timestamp
            && $this->counterHi  === $other->counterHi
            && $this->counterLo  === $other->counterLo
            && $this->entropy    === $other->entropy;
    }
}
