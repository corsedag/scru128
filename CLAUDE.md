# SCRU128 PHP — Laravel Package

## What this is

A pure-PHP implementation of the SCRU128 spec, distributed as a Composer package
with first-class Laravel support (service provider, facade, config). There is no
official PHP implementation from the scru128 org; this is intended to be the
canonical one.

## Spec source (authoritative)

- **Spec version:** v2.1.1
- **Spec README:** https://github.com/scru128/spec/blob/main/README.md
- **Generator tester (test vectors):** https://github.com/scru128/gen_test
- **Base36 reference + test vectors:** https://github.com/scru128/spec/blob/v2.1.1/base36_128.c

The spec README was fetched and verified in full before this implementation was
started. Do not rely on memory or training data for spec details — re-fetch if
in doubt.

## Key spec facts

A SCRU128 ID is a 128-bit unsigned integer with four fields:

```
timestamp (48 bits) | counter_hi (24 bits) | counter_lo (24 bits) | entropy (32 bits)
```

Encoded as a **25-character Base36 lowercase string** (`0-9a-z`). Decoder must
be case-insensitive. Max valid value: `f5lxx1zz5pnorynqglhzmsp33` (2^128 - 1).

Reserved timestamps: `0` and `2^48 - 1` must never be issued as real IDs.

### Generator state machine rules

- `counter_lo`: 24-bit, randomly initialized, incremented per ID within same millisecond. Reset to random on timestamp advance.
- `counter_hi`: 24-bit, randomly initialized, incremented when `counter_lo` overflows. Reset to random when timestamp advances by >= 1 second.
- `entropy`: 32-bit, fresh random value for every new ID.

### Counter overflow

If `counter_lo` overflows within a millisecond: increment `timestamp` by 1,
reset `counter_hi` to 0, reset `counter_lo` to random. Do NOT sleep or error.

### Clock rollback

- Small rollback (≤ ~10s): keep using last generated timestamp, let wall clock catch up.
- Large rollback: reset to wall clock + fresh random counters (or raise if monotonicity is critical).

## Implementation decisions (already decided — do not re-litigate)

- **Pure PHP.** No FFI, no Rust/C extension, no native wrapper.
- **GMP extension** for 128-bit Base36 encoding/decoding arithmetic. GMP is
  standard and available in all mainstream Laravel hosting environments. Require
  it in `composer.json`.
- **No other non-standard dependencies.**
- Stateful generator (not the stateless variant) — proper counter management per spec.
- CSPRNG via `random_bytes()` — cryptographically strong, no `rand()`/`mt_rand()`.

## Package structure (target)

```
src/
  Scru128Id.php          # Value object: holds 4 fields, encode/decode, comparison
  Scru128Generator.php   # Stateful generator: clock, counters, rollback handling
  Scru128ServiceProvider.php
  Facades/Scru128.php
config/
  scru128.php
tests/
  Scru128IdTest.php
  Scru128GeneratorTest.php
composer.json
README.md
CLAUDE.md
```

## PHP conventions

- PHP 8.1+ minimum
- `declare(strict_types=1)` in every file
- Readonly properties where appropriate
- Exceptions: `\InvalidArgumentException` for bad input, `\RuntimeException` for
  generator faults
- No static mutable global state — generator is instantiable; a singleton can be
  provided via the Laravel service container
- PSR-4 autoloading, namespace `Corsedag\Scru128` (adjust if needed)

## Testing

- Pest (Laravel-standard)
- Must validate against test vectors from `gen_test` and `base36_128.c` before
  considering the implementation complete
- Test encode/decode roundtrips, field extraction, counter overflow, clock
  rollback, reserved timestamp rejection, and max-value boundary

## What NOT to do

- Do not use `rand()`, `mt_rand()`, or `uniqid()` anywhere
- Do not assume PHP integers are 64-bit without checking — use GMP for anything
  touching the full 128-bit value
- Do not skip fetching the gen_test vectors before writing generator tests
- Do not publish to Packagist until test vectors pass