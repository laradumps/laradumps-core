<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Buffer, Capture, Dispatcher};
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Payloads\ItemPayload;

beforeEach(function () {
    Buffer::reset();
    $this->seen = [];
    Capture::addSink(fn (array $payload) => $this->seen[] = $payload['type']);
});

afterEach(function () {
    Buffer::reset();
    Dispatcher::reset();
});

it('captures a queued payload at push and holds only its delivery until the flush', function () {
    (new LaraDumps())->send(new ItemPayload('cache', ['op' => 'hit']), withFrame: false, queue: true);

    expect($this->seen)->toBe(['cache'])
        ->and(Buffer::pending())->toHaveCount(1);

    Buffer::flush();

    expect($this->seen)->toBe(['cache'])
        ->and(Buffer::pending())->toBe([]);
});

it('flushes on its own at the item limit', function () {
    foreach (range(1, Buffer::MAX_ITEMS) as $ignored) {
        Buffer::push(['type' => 'cache', 'id' => (string) $ignored]);
    }

    expect($this->seen)->toHaveCount(Buffer::MAX_ITEMS)
        ->and(Buffer::pending())->toBe([]);
});

it('sends held payloads before an immediate dump, keeping their order', function () {
    (new LaraDumps())->send(new ItemPayload('gate', ['ability' => 'view']), withFrame: false, queue: true);
    (new LaraDumps())->send(new ItemPayload('cache', ['op' => 'set']), withFrame: false);

    expect($this->seen)->toBe(['gate', 'cache']);
});
