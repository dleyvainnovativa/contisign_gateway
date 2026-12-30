<?php

use App\Services\Processing\Semaphore;

it('grants up to the limit then refuses, and frees on release', function () {
    $sem = new Semaphore(ttl: 60);

    $a = $sem->acquire('res', 2);
    $b = $sem->acquire('res', 2);
    $c = $sem->acquire('res', 2);

    expect($a)->not->toBeNull()
        ->and($b)->not->toBeNull()
        ->and($c)->toBeNull();          // all slots taken

    $sem->release('res', $a);
    expect($sem->acquire('res', 2))->not->toBeNull(); // a slot freed up
});
