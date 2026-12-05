<?php

declare(strict_types = 1);

arch('does not use debug dump functions')
    ->expect('LaraDumps\LaraDumpsCore')
    ->not->toUse(['dd', 'dump', 'var_dump']);

arch('payloads keep clean layer boundaries')
    ->expect('LaraDumps\LaraDumpsCore\Payloads')
    ->not->toUse([
        'LaraDumps\LaraDumpsCore\Commands',
        'LaraDumps\LaraDumpsCore\Dispatcher',
    ]);

arch('support classes keep clean layer boundaries')
    ->expect('LaraDumps\LaraDumpsCore\Support')
    ->not->toUse('LaraDumps\LaraDumpsCore\Commands');
