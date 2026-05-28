#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Emits SCRU128 IDs to stdout, one per line, forever.
 *
 * Intended to be piped into the scru128 conformance tester:
 *
 *     php bin/scru128-gen.php | scru128-test
 *
 * Press Ctrl-C to stop.
 */

require __DIR__ . '/../vendor/autoload.php';

use Corsedag\Scru128\Scru128Generator;

$gen = new Scru128Generator();

// Line-buffered, unbuffered output so the tester sees a steady stream.
while (true) {
    echo $gen->generate()->encode(), "\n";
}
