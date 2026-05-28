<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Clock Rollback Allowance (milliseconds)
    |--------------------------------------------------------------------------
    |
    | When the system clock moves backward by no more than this many milliseconds
    | the generator keeps issuing IDs at the last known timestamp (monotonic).
    | A rollback larger than this resets the generator to the wall clock.
    |
    */
    'rollback_allowance' => 10_000,

];
