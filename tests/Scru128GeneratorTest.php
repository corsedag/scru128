<?php

declare(strict_types=1);

use Corsedag\Scru128\Scru128Generator;
use Corsedag\Scru128\Scru128Id;

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/**
 * Create a generator whose clock is controlled by a mutable reference.
 * Pass the reference by-reference so the test can advance/rewind time.
 */
function makeGenerator(int &$clock, int $rollbackAllowance = 10_000): Scru128Generator
{
    return new Scru128Generator($rollbackAllowance, function () use (&$clock): int {
        return $clock;
    });
}

// ---------------------------------------------------------------------------
// Basic generation
// ---------------------------------------------------------------------------

describe('basic generation', function () {
    it('generates a valid Scru128Id', function () {
        $id = (new Scru128Generator())->generate();
        expect($id)->toBeInstanceOf(Scru128Id::class);
    });

    it('generated timestamp is within 5 seconds of wall clock', function () {
        $nowMs = (int)(microtime(true) * 1000);
        $id    = (new Scru128Generator())->generate();
        expect($id->timestamp)->toBeGreaterThanOrEqual($nowMs - 5_000)
            ->and($id->timestamp)->toBeLessThanOrEqual($nowMs + 5_000);
    });

    it('never issues reserved timestamp 0', function () {
        // The first call on a fresh generator must produce timestamp > 0.
        $gen = new Scru128Generator();
        expect($gen->generate()->timestamp)->not->toBe(0);
    });

    it('never issues reserved timestamp 2^48-1', function () {
        $gen = new Scru128Generator();
        for ($i = 0; $i < 100; $i++) {
            expect($gen->generate()->timestamp)->not->toBe(Scru128Id::MAX_TIMESTAMP);
        }
    });

    it('generateBulk returns correct count', function () {
        $ids = (new Scru128Generator())->generateBulk(10);
        expect(count($ids))->toBe(10);
    });

    it('generateBulk rejects count < 1', function () {
        expect(fn () => (new Scru128Generator())->generateBulk(0))->toThrow(InvalidArgumentException::class);
    });
});

// ---------------------------------------------------------------------------
// Monotonic ordering
// ---------------------------------------------------------------------------

describe('monotonic ordering', function () {
    it('1000 consecutively generated IDs are strictly monotonically ordered', function () {
        $gen  = new Scru128Generator();
        $prev = $gen->generate();
        for ($i = 0; $i < 999; $i++) {
            $next = $gen->generate();
            expect($prev->compareTo($next))->toBeLessThan(0)
                ->and(strcmp($prev->encode(), $next->encode()))->toBeLessThan(0);
            $prev = $next;
        }
    });
});

// ---------------------------------------------------------------------------
// Counter behaviour within the same millisecond
// ---------------------------------------------------------------------------

describe('counter behaviour', function () {
    it('increments counter_lo within the same millisecond', function () {
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);

        $a = $gen->generate();
        $b = $gen->generate();
        $c = $gen->generate();

        expect($a->timestamp)->toBe($clock)
            ->and($b->timestamp)->toBe($clock)
            ->and($c->timestamp)->toBe($clock);

        expect($b->counterLo)->toBe($a->counterLo + 1);
        expect($c->counterLo)->toBe($a->counterLo + 2);
    });

    it('keeps the same counter_hi within the same millisecond', function () {
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);

        $ids = array_map(fn () => $gen->generate(), range(1, 10));

        $hi = $ids[0]->counterHi;
        foreach ($ids as $id) {
            expect($id->counterHi)->toBe($hi);
        }
    });

    it('resets counter_lo to random on timestamp advance (no two successive resets likely equal)', function () {
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);
        $gen->generate(); // initialise

        $firstLo = $gen->generate()->counterLo;

        // Advance by one ms
        $clock = 1_000_001;
        $afterAdvanceLo = $gen->generate()->counterLo;

        // Both are random 24-bit values — collision probability is 1/2^24. Safe to assert inequality.
        expect($afterAdvanceLo)->not->toBe($firstLo);
    });

    it('randomises entropy for every ID', function () {
        $clock    = 1_000_000;
        $gen      = makeGenerator($clock);
        $entropies = [];
        for ($i = 0; $i < 50; $i++) {
            $entropies[] = $gen->generate()->entropy;
        }
        // All 50 entropy values should be distinct (collision probability is negligible).
        expect(count(array_unique($entropies)))->toBe(50);
    });
});

// ---------------------------------------------------------------------------
// counter_hi reset on >= 1 second advance
// ---------------------------------------------------------------------------

describe('counter_hi reset', function () {
    it('resets counter_hi when timestamp advances by >= 1000 ms', function () {
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);
        $gen->generate(); // initialise

        $beforeHi = $gen->generate()->counterHi;

        // Advance exactly 1 second.
        $clock += 1_000;
        $afterHi = $gen->generate()->counterHi;

        // Both random 24-bit — assert they have been re-rolled (collision chance 1/2^24).
        expect($afterHi)->not->toBe($beforeHi);
    });

    it('refreshes counter_hi once a cumulative second elapses across small advances', function () {
        // Spec: counter_hi is renewed when the timestamp has advanced >= 1s
        // SINCE THE LAST counter_hi RENEWAL — not merely when a single inter-ID
        // gap is >= 1s. Advancing in small steps must still trigger a refresh.
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);
        $startHi = $gen->generate()->counterHi; // renews counter_hi, anchors tsCounterHi=1_000_000

        // Advance 100 ms at a time, staying < 1s per step, until 1s has elapsed.
        $changed = false;
        for ($i = 0; $i < 10; $i++) {
            $clock += 100;
            if ($gen->generate()->counterHi !== $startHi) {
                $changed = true;
            }
        }

        expect($changed)->toBeTrue();
    });

    it('does NOT reset counter_hi for a sub-second advance', function () {
        $clock = 1_000_000;
        $gen   = makeGenerator($clock);
        $firstId = $gen->generate();

        // Advance by 999 ms (less than 1 second).
        $clock += 999;
        $secondId = $gen->generate();

        expect($secondId->counterHi)->toBe($firstId->counterHi);
        expect($secondId->timestamp)->toBe($clock);
    });
});

// ---------------------------------------------------------------------------
// Counter overflow
// ---------------------------------------------------------------------------

describe('counter overflow', function () {
    it('carries counter_lo overflow into counter_hi without borrowing a millisecond', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock);

        // counter_hi=0 → counter_lo overflow increments counter_hi to 1, no ms borrow.
        $gen->setState($clock, 0, Scru128Id::MAX_COUNTER_LO);

        $id = $gen->generate();

        // Spec: counter_hi++, counter_lo = 0; timestamp unchanged.
        expect($id->timestamp)->toBe($clock)
            ->and($id->counterHi)->toBe(1)
            ->and($id->counterLo)->toBe(0);
    });

    it('increments counter_hi when counter_lo overflows (no timestamp borrow yet)', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock);

        // Seed: counter_hi = 5, counter_lo = max. After overflow counter_hi becomes 6.
        $gen->setState($clock, 5, Scru128Id::MAX_COUNTER_LO);
        $id = $gen->generate();

        expect($id->counterHi)->toBe(6)
            ->and($id->counterLo)->toBe(0)
            ->and($id->timestamp)->toBe($clock);
    });

    it('borrows a millisecond when both counters are exhausted', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock);

        // Seed: both counters at max.
        $gen->setState($clock, Scru128Id::MAX_COUNTER_HI, Scru128Id::MAX_COUNTER_LO);
        $id = $gen->generate();

        expect($id->timestamp)->toBe($clock + 1)
            ->and($id->counterHi)->toBe(0);
    });

    it('produces monotonic IDs after counter overflow', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock);
        $gen->setState($clock, Scru128Id::MAX_COUNTER_HI, Scru128Id::MAX_COUNTER_LO);

        $overflowed = $gen->generate();
        $next       = $gen->generate();

        expect($overflowed->compareTo($next))->toBeLessThan(0);
    });
});

// ---------------------------------------------------------------------------
// Clock rollback handling
// ---------------------------------------------------------------------------

describe('clock rollback', function () {
    it('keeps last timestamp on small rollback', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock, rollbackAllowance: 10_000);
        $gen->generate(); // initialise at $clock

        // Roll back 5 seconds (within allowance).
        $clock -= 5_000;
        $id = $gen->generate();

        // ID timestamp must NOT drop — generator keeps the last known timestamp.
        expect($id->timestamp)->toBe(5_000_000);
    });

    it('increments counter_lo during small rollback', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock, rollbackAllowance: 10_000);
        $first = $gen->generate();

        $clock -= 5_000;
        $second = $gen->generate();

        expect($second->counterLo)->toBe($first->counterLo + 1);
    });

    it('resets to wall clock on large rollback', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock, rollbackAllowance: 10_000);
        $gen->generate();

        // Roll back 11 seconds (exceeds allowance).
        $clock -= 11_000;
        $id = $gen->generate();

        expect($id->timestamp)->toBe($clock);
    });

    it('remains monotonic when counter overflows during small rollback', function () {
        $clock = 5_000_000;
        $gen   = makeGenerator($clock, rollbackAllowance: 10_000);
        $gen->setState($clock, 0, Scru128Id::MAX_COUNTER_LO - 2);

        $clock -= 100; // small rollback
        $ids = array_map(fn () => $gen->generate(), range(1, 10));

        for ($i = 1; $i < count($ids); $i++) {
            expect($ids[$i - 1]->compareTo($ids[$i]))->toBeLessThan(0);
        }
    });
});

// ---------------------------------------------------------------------------
// setState validation
// ---------------------------------------------------------------------------

describe('setState', function () {
    it('accepts valid state', function () {
        $gen = new Scru128Generator();
        $gen->setState(1_000_000, 100, 200);
        $id = $gen->generate();
        // The generator was seeded at 1_000_000; real clock is in the future so
        // timestamp will be >= 1_000_000.
        expect($id->timestamp)->toBeGreaterThanOrEqual(1_000_000);
    });

    it('rejects out-of-range counter_hi', function () {
        expect(fn () => (new Scru128Generator())->setState(1, Scru128Id::MAX_COUNTER_HI + 1, 0))
            ->toThrow(InvalidArgumentException::class);
    });

    it('rejects out-of-range counter_lo', function () {
        expect(fn () => (new Scru128Generator())->setState(1, 0, Scru128Id::MAX_COUNTER_LO + 1))
            ->toThrow(InvalidArgumentException::class);
    });
});
