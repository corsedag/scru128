# scru128-php

Pure-PHP implementation of the [SCRU128](https://github.com/scru128/spec) identifier spec (v2.1.1), packaged as a Composer library with first-class Laravel support.

## Requirements

- PHP 8.1+
- `ext-gmp` (standard on all major hosting platforms)

## Installation

```bash
composer require corsedag/scru128
```

Laravel auto-discovers the service provider. To publish the config:

```bash
php artisan vendor:publish --tag=scru128-config
```

## Usage

### Standalone

```php
use Corsedag\Scru128\Scru128Generator;
use Corsedag\Scru128\Scru128Id;

$gen = new Scru128Generator();

$id = $gen->generate();       // Scru128Id
echo $id;                     // "0372hg16csmsm50l8dikcvukc"
echo $id->timestamp;          // Unix ms
echo $id->counterHi;
echo $id->counterLo;
echo $id->entropy;

// Decode from string
$id = Scru128Id::fromString('0372hg16csmsm50l8dikcvukc');
```

### Backfilling with a past timestamp

To assign IDs to historical records so they sort by their original creation
time, build an ID directly from a timestamp (Unix milliseconds). The counter
and entropy fields are filled with CSPRNG randomness. Do **not** use the
generator for this — it is monotonic-forward and treats past times as clock
rollback.

```php
$ms = $createdAt->getTimestampMs();         // Carbon; or (int) $dt->format('Uv')
$id = Scru128Id::fromTimestamp($ms);
```

IDs from `fromTimestamp()` sort chronologically by timestamp. IDs sharing the
same millisecond are unique but have no guaranteed order among themselves; if
you need that, manage `counter_lo` yourself via the constructor.

### Laravel (Facade)

```php
use Corsedag\Scru128\Facades\Scru128;

$id = Scru128::generate();
$ids = Scru128::generateBulk(100);
```

### Laravel (DI)

```php
use Corsedag\Scru128\Scru128Generator;

class UserService
{
    public function __construct(private Scru128Generator $scru128) {}

    public function create(): void
    {
        $id = $this->scru128->generate();
    }
}
```

## What is SCRU128?

A SCRU128 ID is a 128-bit unsigned integer with four fields:

```
timestamp (48 bits) | counter_hi (24 bits) | counter_lo (24 bits) | entropy (32 bits)
```

Encoded as a **25-character Base36 lowercase string** (`0-9a-z`). IDs are sortable by generation time both as integers and as strings.

## Running tests

```bash
composer install
./vendor/bin/pest
```

## License

MIT
