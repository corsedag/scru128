<?php

declare(strict_types=1);

namespace Corsedag\Scru128;

use Closure;
use InvalidArgumentException;

/**
 * Stateful SCRU128 generator.
 *
 * Maintains timestamp, counter_hi, and counter_lo across calls to ensure
 * monotonically ordered output. entropy is always freshly randomised.
 *
 * Not thread-safe. If shared across threads/fibers, wrap calls in a mutex.
 */
class Scru128Generator
{
    private int $timestamp  = 0;
    private int $counterHi  = 0;
    private int $counterLo  = 0;

    /** Timestamp at which counter_hi was last renewed; drives the once-per-second refresh. */
    private int $tsCounterHi = 0;

    /** Milliseconds of clock rollback tolerated before resetting state. */
    private readonly int $rollbackAllowance;

    /** Returns current Unix time in milliseconds. Injected for testing. */
    private readonly Closure $clock;

    public function __construct(
        int $rollbackAllowance = 10_000,
        ?Closure $clock = null,
    ) {
        $this->rollbackAllowance = $rollbackAllowance;
        $this->clock = $clock ?? static fn(): int => (int)(microtime(true) * 1000.0);
    }

    /** Generates a new, monotonically ordered SCRU128 identifier. */
    public function generate(): Scru128Id
    {
        $now = ($this->clock)();

        if ($now > $this->timestamp) {
            // Timestamp advanced: adopt it and re-roll counter_lo.
            $this->timestamp = $now;
            $this->counterLo = $this->randomBits24();
        } elseif ($now + $this->rollbackAllowance > $this->timestamp) {
            // Same millisecond, or a rollback within tolerance: keep the last
            // timestamp and increment counters to preserve monotonicity.
            $this->incrementCounters();
        } else {
            // Large rollback beyond tolerance: reset to wall clock with fresh
            // counters. Clearing tsCounterHi forces a counter_hi renewal below.
            $this->tsCounterHi = 0;
            $this->timestamp   = $now;
            $this->counterLo   = $this->randomBits24();
        }

        // Renew counter_hi when a second or more has elapsed since its last
        // renewal (so it behaves as a once-per-second entropy field), or on the
        // very first generation. Spec: counter_hi is reset "when timestamp has
        // moved forward by one second or more since the last renewal of counter_hi".
        if ($this->tsCounterHi < 1 || $this->timestamp - $this->tsCounterHi >= 1_000) {
            $this->tsCounterHi = $this->timestamp;
            $this->counterHi   = $this->randomBits24();
        }

        return new Scru128Id(
            $this->timestamp,
            $this->counterHi,
            $this->counterLo,
            $this->randomBits32(),
        );
    }

    /** Generates $count monotonically ordered SCRU128 identifiers. */
    public function generateBulk(int $count): array
    {
        if ($count < 1) {
            throw new InvalidArgumentException("count must be >= 1");
        }
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = $this->generate();
        }
        return $ids;
    }

    /**
     * Sets the generator's internal counter state directly.
     *
     * Useful for persistence (restoring state across restarts) and testing.
     */
    public function setState(int $timestamp, int $counterHi, int $counterLo): void
    {
        if ($timestamp < 0 || $timestamp > Scru128Id::MAX_TIMESTAMP) {
            throw new InvalidArgumentException("timestamp out of range");
        }
        if ($counterHi < 0 || $counterHi > Scru128Id::MAX_COUNTER_HI) {
            throw new InvalidArgumentException("counter_hi out of range");
        }
        if ($counterLo < 0 || $counterLo > Scru128Id::MAX_COUNTER_LO) {
            throw new InvalidArgumentException("counter_lo out of range");
        }
        $this->timestamp   = $timestamp;
        $this->counterHi   = $counterHi;
        $this->counterLo   = $counterLo;
        // Anchor the counter_hi renewal clock to the seeded timestamp so the
        // supplied counter_hi survives until a full second elapses.
        $this->tsCounterHi = $timestamp;
    }

    /**
     * Increments counter_lo; cascades overflow through counter_hi and timestamp
     * per the spec counter-overflow procedure.
     */
    private function incrementCounters(): void
    {
        $this->counterLo++;

        if ($this->counterLo > Scru128Id::MAX_COUNTER_LO) {
            // counter_lo overflowed: carry into counter_hi, reset counter_lo to 0.
            $this->counterHi++;
            $this->counterLo = 0;

            if ($this->counterHi > Scru128Id::MAX_COUNTER_HI) {
                // Both counters exhausted within one ms: borrow a ms from timestamp.
                $this->timestamp++;
                $this->counterHi  = 0;
                $this->counterLo  = $this->randomBits24();
            }
        }
    }

    private function randomBits24(): int
    {
        $b = random_bytes(3);
        return (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]);
    }

    private function randomBits32(): int
    {
        $b = random_bytes(4);
        return (ord($b[0]) << 24) | (ord($b[1]) << 16) | (ord($b[2]) << 8) | ord($b[3]);
    }
}
