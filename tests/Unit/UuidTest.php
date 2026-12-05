<?php

use LaraDumps\LaraDumpsCore\Support\Uuid;

it('generates random version 4 uuids', function () {
    $ids = array_map(fn () => Uuid::v4(), range(1, 50));

    expect($ids)->each->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and(array_unique($ids))->toHaveCount(50);
});
