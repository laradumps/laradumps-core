<?php

use LaraDumps\LaraDumpsCore\Dispatcher\Capture;

beforeEach(function () {
    $this->sent = [];

    Capture::addSink(function (array $item) {
        $this->sent[] = $item;
    });
});

afterEach(function () {
    Capture::reset();
});

it('sends the original JSON as a single string dump with the chained options', function () {
    $query = '{"id":9223372036854775808, "path":"\/search", "filters":{}}';

    ds($query)->label('query')->json(prettyPrint: false)->toScreen('search');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['type'])->toBe('dump')
        ->and($this->sent[0]['body'])->toBe([
            'dump'          => $query,
            'variable_type' => 'string',
            'variable_name' => '$query',
        ])
        ->and($this->sent[0]['ui'])->toMatchArray(['label' => 'query', 'screen' => 'search']);
});

it('keeps the entire JSON text when json is called without options', function () {
    $query = '["' . str_repeat('a', 60000) . '"]';

    expect(ds($query)->json()->pass())->toBe($query);
    expect($this->sent[0]['body']['dump'])->toBe($query);
});

it('keeps the JSON viewer by default or when requested', function () {
    ds('[]');
    ds('{}')->json(prettyPrint: true);

    expect(array_column($this->sent, 'type'))->toBe(['json', 'json'])
        ->and(array_column($this->sent, 'body'))->toBe([['string' => '[]'], ['string' => '{}']]);
});

it('only affects the pending JSON string', function () {
    ds()->json();
    ds('plain text')->json();
    ds('{}', '[]')->json();

    expect(array_column($this->sent, 'type'))->toBe(['dump', 'json', 'dump'])
        ->and($this->sent[0]['body']['dump'])->toBe('plain text')
        ->and($this->sent[2]['body']['dump'])->toBe('[]');
});
