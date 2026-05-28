<?php

declare(strict_types=1);

namespace Corsedag\Scru128\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Corsedag\Scru128\Scru128Id generate()
 * @method static \Corsedag\Scru128\Scru128Id[] generateBulk(int $count)
 *
 * @see \Corsedag\Scru128\Scru128Generator
 */
class Scru128 extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'scru128';
    }
}
