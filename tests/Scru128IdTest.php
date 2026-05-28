<?php

declare(strict_types=1);

use Corsedag\Scru128\Scru128Id;

// ---------------------------------------------------------------------------
// Construction and field extraction
// ---------------------------------------------------------------------------

describe('constructor', function () {
    it('stores all four fields', function () {
        $id = new Scru128Id(0x017fee7fef41, 0x7e2b34, 0x32ac2e, 0xc553687c);
        expect($id->timestamp)->toBe(0x017fee7fef41)
            ->and($id->counterHi)->toBe(0x7e2b34)
            ->and($id->counterLo)->toBe(0x32ac2e)
            ->and($id->entropy)->toBe(0xc553687c);
    });

    it('accepts boundary values', function () {
        $id = new Scru128Id(Scru128Id::MAX_TIMESTAMP, Scru128Id::MAX_COUNTER_HI, Scru128Id::MAX_COUNTER_LO, Scru128Id::MAX_ENTROPY);
        expect($id->timestamp)->toBe(Scru128Id::MAX_TIMESTAMP);
    });

    it('accepts zero for all fields', function () {
        $id = new Scru128Id(0, 0, 0, 0);
        expect($id->timestamp)->toBe(0);
    });

    it('rejects negative timestamp', function () {
        expect(fn () => new Scru128Id(-1, 0, 0, 0))->toThrow(InvalidArgumentException::class);
    });

    it('rejects timestamp beyond 48 bits', function () {
        expect(fn () => new Scru128Id(Scru128Id::MAX_TIMESTAMP + 1, 0, 0, 0))->toThrow(InvalidArgumentException::class);
    });

    it('rejects counter_hi beyond 24 bits', function () {
        expect(fn () => new Scru128Id(1, Scru128Id::MAX_COUNTER_HI + 1, 0, 0))->toThrow(InvalidArgumentException::class);
    });

    it('rejects counter_lo beyond 24 bits', function () {
        expect(fn () => new Scru128Id(1, 0, Scru128Id::MAX_COUNTER_LO + 1, 0))->toThrow(InvalidArgumentException::class);
    });

    it('rejects entropy beyond 32 bits', function () {
        expect(fn () => new Scru128Id(1, 0, 0, Scru128Id::MAX_ENTROPY + 1))->toThrow(InvalidArgumentException::class);
    });
});

// ---------------------------------------------------------------------------
// fromTimestamp factory (backfilling)
// ---------------------------------------------------------------------------

describe('fromTimestamp', function () {
    it('stamps the given timestamp', function () {
        $ms = 1_614_852_000_000; // 2021-03-04 10:00:00 UTC
        expect(Scru128Id::fromTimestamp($ms)->timestamp)->toBe($ms);
    });

    it('fills counter and entropy fields within range', function () {
        $id = Scru128Id::fromTimestamp(1_614_852_000_000);
        expect($id->counterHi)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(Scru128Id::MAX_COUNTER_HI)
            ->and($id->counterLo)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(Scru128Id::MAX_COUNTER_LO)
            ->and($id->entropy)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(Scru128Id::MAX_ENTROPY);
    });

    it('randomises fields across calls with the same timestamp', function () {
        $ms = 1_614_852_000_000;
        $ids = [];
        for ($i = 0; $i < 50; $i++) {
            $ids[] = (string) Scru128Id::fromTimestamp($ms);
        }
        // All distinct — collision probability is negligible (80 random bits).
        expect(count(array_unique($ids)))->toBe(50);
    });

    it('produces IDs that sort chronologically by timestamp', function () {
        $earlier = Scru128Id::fromTimestamp(1_614_852_000_000); // 2021
        $later   = Scru128Id::fromTimestamp(1_735_689_600_000); // 2025
        expect($earlier->compareTo($later))->toBeLessThan(0)
            ->and(strcmp($earlier->encode(), $later->encode()))->toBeLessThan(0);
    });

    it('accepts boundary timestamps', function () {
        expect(Scru128Id::fromTimestamp(0)->timestamp)->toBe(0)
            ->and(Scru128Id::fromTimestamp(Scru128Id::MAX_TIMESTAMP)->timestamp)->toBe(Scru128Id::MAX_TIMESTAMP);
    });

    it('rejects an out-of-range timestamp', function () {
        expect(fn () => Scru128Id::fromTimestamp(Scru128Id::MAX_TIMESTAMP + 1))
            ->toThrow(InvalidArgumentException::class);
    });

    it('round-trips through encode/fromString', function () {
        $id = Scru128Id::fromTimestamp(1_614_852_000_000);
        expect(Scru128Id::fromString((string) $id)->equals($id))->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Encoding — spec test vectors from base36_128.c
// ---------------------------------------------------------------------------

describe('encode', function () {
    it('encodes all-zero fields to all-zero string', function () {
        expect((new Scru128Id(0, 0, 0, 0))->encode())->toBe('0000000000000000000000000');
    });

    it('encodes to exactly 25 characters', function () {
        expect(strlen((new Scru128Id(1, 1, 1, 1))->encode()))->toBe(25);
    });

    it('encodes max value correctly', function () {
        $id = new Scru128Id(
            Scru128Id::MAX_TIMESTAMP,
            Scru128Id::MAX_COUNTER_HI,
            Scru128Id::MAX_COUNTER_LO,
            Scru128Id::MAX_ENTROPY,
        );
        expect($id->encode())->toBe('f5lxx1zz5pnorynqglhzmsp33');
    });

    it('encodes base36_128.c vector 2', function () {
        // bytes: 01 7f ee 7f ef 41  7e 2b 34  32 ac 2e  c5 53 68 7c
        $id = new Scru128Id(0x017fee7fef41, 0x7e2b34, 0x32ac2e, 0xc553687c);
        expect($id->encode())->toBe('0372hg16csmsm50l8dikcvukc');
    });

    it('encodes base36_128.c vector 3', function () {
        // bytes: 01 7f ee 7f ef 42  7e 2b 34  6c 0f f4  14 bb cf fd
        $id = new Scru128Id(0x017fee7fef42, 0x7e2b34, 0x6c0ff4, 0x14bbcffd);
        expect($id->encode())->toBe('0372hg16cy3nowracls909wcd');
    });

    it('encodes base36_128.c vector 4', function () {
        // bytes: 01 7f ef 39 c2 64  1b a5 6a  94 83 18  88 41 e0 5a
        $id = new Scru128Id(0x017fef39c264, 0x1ba56a, 0x948318, 0x8841e05a);
        expect($id->encode())->toBe('0372ijojuxuhjsfkeryi2mrtm');
    });

    it('produces only lowercase output', function () {
        $s = (new Scru128Id(Scru128Id::MAX_TIMESTAMP, Scru128Id::MAX_COUNTER_HI, Scru128Id::MAX_COUNTER_LO, Scru128Id::MAX_ENTROPY))->encode();
        expect($s)->toBe(strtolower($s));
    });

    it('is the same as __toString', function () {
        $id = new Scru128Id(0x017fee7fef41, 0x7e2b34, 0x32ac2e, 0xc553687c);
        expect((string) $id)->toBe($id->encode());
    });
});

// ---------------------------------------------------------------------------
// Decoding / fromString
// ---------------------------------------------------------------------------

describe('fromString', function () {
    it('decodes all-zero string', function () {
        $id = Scru128Id::fromString('0000000000000000000000000');
        expect($id->timestamp)->toBe(0)
            ->and($id->counterHi)->toBe(0)
            ->and($id->counterLo)->toBe(0)
            ->and($id->entropy)->toBe(0);
    });

    it('decodes max-value string', function () {
        $id = Scru128Id::fromString('f5lxx1zz5pnorynqglhzmsp33');
        expect($id->timestamp)->toBe(Scru128Id::MAX_TIMESTAMP)
            ->and($id->counterHi)->toBe(Scru128Id::MAX_COUNTER_HI)
            ->and($id->counterLo)->toBe(Scru128Id::MAX_COUNTER_LO)
            ->and($id->entropy)->toBe(Scru128Id::MAX_ENTROPY);
    });

    it('decodes base36_128.c vector 2', function () {
        $id = Scru128Id::fromString('0372hg16csmsm50l8dikcvukc');
        expect($id->timestamp)->toBe(0x017fee7fef41)
            ->and($id->counterHi)->toBe(0x7e2b34)
            ->and($id->counterLo)->toBe(0x32ac2e)
            ->and($id->entropy)->toBe(0xc553687c);
    });

    it('decodes base36_128.c vector 3', function () {
        $id = Scru128Id::fromString('0372hg16cy3nowracls909wcd');
        expect($id->timestamp)->toBe(0x017fee7fef42)
            ->and($id->counterHi)->toBe(0x7e2b34)
            ->and($id->counterLo)->toBe(0x6c0ff4)
            ->and($id->entropy)->toBe(0x14bbcffd);
    });

    it('decodes base36_128.c vector 4', function () {
        $id = Scru128Id::fromString('0372ijojuxuhjsfkeryi2mrtm');
        expect($id->timestamp)->toBe(0x017fef39c264)
            ->and($id->counterHi)->toBe(0x1ba56a)
            ->and($id->counterLo)->toBe(0x948318)
            ->and($id->entropy)->toBe(0x8841e05a);
    });

    it('is case-insensitive', function () {
        $lower = Scru128Id::fromString('0372hg16csmsm50l8dikcvukc');
        $upper = Scru128Id::fromString('0372HG16CSMSM50L8DIKCVUKC');
        $mixed = Scru128Id::fromString('0372Hg16CsMsM50l8DiKcVuKc');
        expect($lower->equals($upper))->toBeTrue()
            ->and($lower->equals($mixed))->toBeTrue();
    });

    it('rejects strings shorter than 25 chars', function () {
        expect(fn () => Scru128Id::fromString('0372hg16csmsm50l8dikcvuk'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects strings longer than 25 chars', function () {
        expect(fn () => Scru128Id::fromString('0372hg16csmsm50l8dikcvukcc'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects invalid characters', function () {
        expect(fn () => Scru128Id::fromString('0372hg16csmsm50l8dikcvu+c'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects value above 128-bit max (f5lxx1zz5pnorynqglhzmsp34)', function () {
        expect(fn () => Scru128Id::fromString('f5lxx1zz5pnorynqglhzmsp34'))->toThrow(InvalidArgumentException::class);
    });

    it('rejects all-z string (way beyond max)', function () {
        expect(fn () => Scru128Id::fromString('zzzzzzzzzzzzzzzzzzzzzzzzz'))->toThrow(InvalidArgumentException::class);
    });
});

// ---------------------------------------------------------------------------
// Round-trip encode/decode
// ---------------------------------------------------------------------------

describe('roundtrip', function () {
    it('encode then fromString returns equal ID', function () {
        $original = new Scru128Id(0x017fee7fef41, 0x7e2b34, 0x32ac2e, 0xc553687c);
        $decoded  = Scru128Id::fromString($original->encode());
        expect($decoded->equals($original))->toBeTrue();
    });

    it('fromString then encode returns same string (lowercase)', function () {
        $s       = '0372ijojuxuhjsfkeryi2mrtm';
        $encoded = Scru128Id::fromString($s)->encode();
        expect($encoded)->toBe($s);
    });

    it('fromString with uppercase then encode returns lowercase', function () {
        $encoded = Scru128Id::fromString('0372IJOJUXUHJSFKERYI2MRTM')->encode();
        expect($encoded)->toBe('0372ijojuxuhjsfkeryi2mrtm');
    });
});

// ---------------------------------------------------------------------------
// Comparison
// ---------------------------------------------------------------------------

describe('compareTo', function () {
    it('returns 0 for equal IDs', function () {
        $a = new Scru128Id(1000, 10, 20, 30);
        $b = new Scru128Id(1000, 10, 20, 30);
        expect($a->compareTo($b))->toBe(0);
    });

    it('orders by timestamp first', function () {
        $earlier = new Scru128Id(999, 0xFFFFFF, 0xFFFFFF, 0xFFFFFFFF);
        $later   = new Scru128Id(1000, 0, 0, 0);
        expect($earlier->compareTo($later))->toBeLessThan(0)
            ->and($later->compareTo($earlier))->toBeGreaterThan(0);
    });

    it('orders by counter_hi when timestamp equal', function () {
        $lo = new Scru128Id(1000, 5, 0xFFFFFF, 0xFFFFFFFF);
        $hi = new Scru128Id(1000, 6, 0, 0);
        expect($lo->compareTo($hi))->toBeLessThan(0);
    });

    it('orders by counter_lo when timestamp and counter_hi equal', function () {
        $lo = new Scru128Id(1000, 5, 5, 0xFFFFFFFF);
        $hi = new Scru128Id(1000, 5, 6, 0);
        expect($lo->compareTo($hi))->toBeLessThan(0);
    });

    it('orders by entropy when other fields equal', function () {
        $lo = new Scru128Id(1000, 5, 5, 99);
        $hi = new Scru128Id(1000, 5, 5, 100);
        expect($lo->compareTo($hi))->toBeLessThan(0);
    });

    it('string sort order matches compareTo', function () {
        $a = new Scru128Id(999, 0, 0, 0);
        $b = new Scru128Id(1000, 0, 0, 0);
        expect(strcmp($a->encode(), $b->encode()))->toBeLessThan(0);
        expect($a->compareTo($b))->toBeLessThan(0);
    });
});

describe('equals', function () {
    it('returns true for identical fields', function () {
        expect((new Scru128Id(1, 2, 3, 4))->equals(new Scru128Id(1, 2, 3, 4)))->toBeTrue();
    });

    it('returns false when any field differs', function () {
        $base = new Scru128Id(1, 2, 3, 4);
        expect($base->equals(new Scru128Id(2, 2, 3, 4)))->toBeFalse()
            ->and($base->equals(new Scru128Id(1, 3, 3, 4)))->toBeFalse()
            ->and($base->equals(new Scru128Id(1, 2, 4, 4)))->toBeFalse()
            ->and($base->equals(new Scru128Id(1, 2, 3, 5)))->toBeFalse();
    });
});
