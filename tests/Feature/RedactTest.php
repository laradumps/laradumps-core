<?php

use LaraDumps\LaraDumpsCore\Actions\Redact;

it('matches the shared redaction fixture', function () {
    $fixture = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/redact-cases.json'), true);

    expect($fixture['cases'])->toBeArray()->not->toBeEmpty();

    foreach ($fixture['cases'] as $case) {
        $result = Redact::apply($case['input'], $case['extra']);

        expect($result['value'])->toEqual($case['value'])
            ->and($result['count'])->toBe($case['count'])
            ->and($result['keys'])->toBe($case['keys']);
    }
});

it('does not mutate the input', function () {
    $input = ['user' => ['password' => 'secret', 'name' => 'Ada']];
    $copy  = $input;

    Redact::apply($input);

    expect($input)->toBe($copy);
});
