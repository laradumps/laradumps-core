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

    ds($query)->label('query')->raw()->toScreen('search');

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0]['type'])->toBe('dump')
        ->and($this->sent[0]['body'])->toBe([
            'dump'          => $query,
            'variable_type' => 'string',
            'variable_name' => '$query',
        ])
        ->and($this->sent[0]['ui'])->toMatchArray(['label' => 'query', 'screen' => 'search']);
});

it('keeps the entire JSON text when using raw()', function () {
    $query = '["' . str_repeat('a', 60000) . '"]';

    expect(ds($query)->raw()->pass())->toBe($query);
    expect($this->sent[0]['body']['dump'])->toBe($query);
});

it('keeps the JSON viewer by default', function () {
    ds('[]');
    ds('{}');

    expect(array_column($this->sent, 'type'))->toBe(['json', 'json'])
        ->and(array_column($this->sent, 'body'))->toBe([['string' => '[]'], ['string' => '{}']]);
});

it('only changes how JSON is displayed before validation sends the dump', function () {
    ds('{}')->raw()->isJson();
    ds('{}')->isJson()->raw();
    ds('[]')->raw()->contains('[');
    ds('[]')->contains('[')->raw();

    expect(array_column($this->sent, 'type'))->toBe([
        'dump', 'json_validate', 'json', 'json_validate',
        'dump', 'validate', 'json', 'validate',
    ]);
});

it('only affects the pending JSON string', function () {
    ds()->raw();
    ds('plain text')->raw();
    ds('{}', '[]')->raw();

    expect(array_column($this->sent, 'type'))->toBe(['dump', 'json', 'dump'])
        ->and($this->sent[0]['body']['dump'])->toBe('plain text')
        ->and($this->sent[2]['body']['dump'])->toBe('[]');
});
