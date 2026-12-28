<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Capture, Repeats};
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Support\CodeSnippet;

/** @return list<array<mixed>> what each chain sent, in order */
function traced(callable $dump): array
{
    $sent = [];
    Capture::addSink(function (array $item) use (&$sent) {
        $sent[] = $item;
    }, 'trace-test');

    $dump();
    Capture::reset();

    return $sent;
}

function traceAlone(): void
{
    (new LaraDumps())->trace();
}

function traceValue(int $value): void
{
    (new LaraDumps())->write($value)->trace();
}

function firstCaller(): void
{
    traceValue(5000);
}

function secondCaller(): void
{
    traceValue(5000);
}

it('sends a card of its own with the line, who called it and the code around both', function () {
    [$item] = traced(fn () => traceAlone());
    $lines  = file(__FILE__);

    expect($item['type'])->toBe('trace')
        ->and($item['body'])->toBe([])
        ->and($item['snippet'][0]['file'])->toBe(__FILE__)
        ->and($item['snippet'][0]['route'])->toBe('traceAlone')
        ->and($lines[$item['snippet'][0]['line'] - 1])->toContain('->trace()')
        ->and($item['snippet'][0]['snippet'][$item['snippet'][0]['line']])->toContain('->trace()')
        ->and($lines[$item['snippet'][1]['line'] - 1])->toContain('traceAlone()');
});

it('rides on the dump it is chained to, as one item', function () {
    $sent = traced(fn () => firstCaller());

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['type'])->toBe('dump')
        ->and($sent[0]['body']['dump'])->toBe(5000)
        ->and(array_column(array_slice($sent[0]['snippet'], 0, 2), 'route'))->toBe(['traceValue', 'firstCaller']);
});

it('keeps label and color chained after it in the same item', function () {
    $sent = traced(function () {
        (new LaraDumps())->trace()->label('checkout')->red();
    });

    expect($sent)->toHaveCount(1)
        ->and($sent[0]['ui'])->toMatchArray(['label' => 'checkout', 'color' => 'red']);
});

it('is a second card, with its own id, after a dump that was already sent', function () {
    $sent = traced(function () {
        (new LaraDumps())->table([['id' => 1]])->trace();
    });

    expect(array_column($sent, 'type'))->toBe(['table', 'trace'])
        ->and($sent[0]['id'])->not->toBe($sent[1]['id']);
});

it('is a repeat only when the same line was reached the same way', function () {
    $sent = traced(function () {
        foreach ([1, 2] as $ignored) {
            firstCaller();
        }
        secondCaller();
    });
    [$first, $again, $other] = array_map(Repeats::fingerprint(...), $sent);

    expect($first)->toBe($again)->not->toBe($other);

    $alone = traced(function () {
        foreach ([1, 2] as $ignored) {
            traceAlone();
        }
        traceAlone();
    });
    [$first, $again, $other] = array_map(Repeats::fingerprint(...), $alone);

    expect($first)->not->toBeNull()->toBe($again)->not->toBe($other);
});

it('is not a repeat once the code around the line was edited', function () {
    [$item] = traced(fn () => traceAlone());
    $edited = $item;
    $line   = $item['snippet'][0]['line'];

    $edited['snippet'][0]['snippet'][$line] = 'ds()->trace(); // edited';

    expect(Repeats::fingerprint($edited))->not->toBe(Repeats::fingerprint($item));
});

it('leaves the code of vendor frames out only when asked', function () {
    $vendor = dirname(__DIR__, 2) . '/vendor/autoload.php';
    $calls  = [['file' => $vendor, 'line' => 3, 'function' => 'run'], ['file' => __FILE__, 'line' => 3, 'function' => 'app']];

    [$skipped, $app] = (new CodeSnippet(appOnly: true))->fromDebugBacktrace($calls);
    [$read]          = (new CodeSnippet())->fromDebugBacktrace($calls);

    expect($skipped['snippet'])->toBe([])
        ->and($skipped['line'])->toBe(3)
        ->and($app['snippet'])->toHaveKey(3)
        ->and($read['snippet'])->toHaveKey(3);
});

it('stops at 200 frames, so a runaway recursion stays small', function () {
    $deep = function (int $left) use (&$deep): void {
        $left === 0 ? (new LaraDumps())->trace() : $deep($left - 1);
    };

    [$item] = traced(fn () => $deep(400));

    expect($item['snippet'])->toHaveCount(200);
});
