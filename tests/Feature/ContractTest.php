<?php

use LaraDumps\LaraDumpsCore\Actions\Envelope;
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Payloads\{PatchPayload, Payload};

/** LaraDumps that records the v5 items it would dispatch. */
function recordingDumps(array &$sent): LaraDumps
{
    return new class ($sent) extends LaraDumps {
        public function __construct(private array &$sent)
        {
            parent::__construct();
        }

        protected function dispatchPayload(Payload $payload): void
        {
            $this->sent[] = $payload->toArray();
        }
    };
}

it('sends a chained dump once, with its label, color and screen folded in', function () {
    $sent = [];

    recordingDumps($sent)->write(['a' => 1])->label('cart')->color('red')->toScreen('orders')->origin('app/Cart.php', 7);

    expect($sent)->toHaveCount(1);

    $item = $sent[0];

    expect($item['type'])->toBe('dump')
        ->and($item['ui'])->toBe(['screen' => 'orders', 'label' => 'cart', 'color' => 'red'])
        ->and($item['src'])->toBe(['file' => 'app/Cart.php', 'line' => 7])
        ->and($item['at'])->toBeInt();
});

it('points a held dump at the file and line it is given', function () {
    $sent = [];

    recordingDumps($sent)->write(['a' => 1])->label('probe')->origin(appBasePath() . DIRECTORY_SEPARATOR . 'app/Http/Controllers/OrderController.php', 21)->write('next');

    expect($sent[0]['src'])->toBe(['file' => 'app/Http/Controllers/OrderController.php', 'line' => 21])
        ->and($sent[1]['src']['file'] ?? null)->not->toBe('app/Http/Controllers/OrderController.php');
});

it('sends the held dump before the next one, so order is kept', function () {
    $sent = [];

    recordingDumps($sent)->write('first')->label('one')->write('second');

    expect($sent)->toHaveCount(2)
        ->and($sent[0]['ui']['label'])->toBe('one')
        ->and($sent[1])->not->toHaveKey('ui');
});

it('turns a standalone label into a patch of the dump it names', function () {
    $patch = new PatchPayload(['label' => 'cart']);
    $patch->setNotificationId('abc');

    expect($patch->toArray())->toBe(['id' => 'abc:label', 'type' => 'patch', 'body' => ['ref' => 'abc', 'set' => ['label' => 'cart']]]);
});

it('wraps items in a frame with the shape of the shared contract fixture', function () {
    $fixture = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/contract/frame-dump.json'), true);
    $frame   = Envelope::frame([['id' => 'x', 'type' => 'dump', 'at' => 1500, 'body' => ['ld' => 1]]]);

    expect($frame['v'])->toBe($fixture['v'])
        ->and(array_keys($frame))->toBe(array_keys($fixture))
        ->and($frame['items'][0])->toBe(['id' => 'x', 'type' => 'dump', 'at' => 1500, 'body' => ['ld' => 1]]);
});

it('sends what every item shares once on the frame', function () {
    $frame = Envelope::frame([
        ['id' => 'a', 'type' => 'dump', 'trace' => 't1', 'ctx' => ['user' => 1], 'body' => []],
        ['id' => 'b', 'type' => 'dump', 'trace' => 't1', 'ctx' => ['user' => 2], 'body' => []],
    ]);

    expect($frame['trace'])->toBe('t1')
        ->and($frame)->not->toHaveKey('ctx')
        ->and($frame['items'][0])->toBe(['id' => 'a', 'type' => 'dump', 'ctx' => ['user' => 1], 'body' => []])
        ->and($frame['items'][1])->not->toHaveKey('trace');
});

it('sends the v5 short type names, with a kind where two v4 types share one', function () {
    $types = ['log_application', 'jobs', 'time_track', 'validate', 'json_validate', 'mailable', 'mail', 'dump'];
    $frame = Envelope::frame(array_map(fn (string $type): array => ['id' => $type, 'type' => $type, 'body' => ['a' => 1]], $types));

    expect(array_column($frame['items'], 'type'))->toBe(['log', 'job', 'time', 'check', 'check', 'mail', 'mail', 'dump'])
        ->and(array_column(array_column($frame['items'], 'body'), 'kind'))->toBe(['contains', 'json', 'mailable'])
        ->and($frame['items'][3]['body'])->toBe(['kind' => 'contains', 'a' => 1])
        ->and($frame['items'][6]['body'])->toBe(['a' => 1]);
});
