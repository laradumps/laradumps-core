<?php

use LaraDumps\LaraDumpsCore\Actions\WireEncoder;
use PHPUnit\Framework\TestCase;

uses(TestCase::class);

describe('WireEncoder::encode()', function () {
    it('returns raw string for string input', function () {
        [$value, $id] = WireEncoder::encode('hello');

        expect($value)->toBe('hello')
            ->and($id)->toBeString()->not->toBeEmpty();
    });

    it('returns raw int for integer input', function () {
        [$value, $id] = WireEncoder::encode(42);

        expect($value)->toBe(42);
    });

    it('returns raw bool for boolean input', function () {
        [$value] = WireEncoder::encode(true);
        expect($value)->toBeTrue();

        [$value] = WireEncoder::encode(false);
        expect($value)->toBeFalse();
    });

    it('returns null for null input', function () {
        [$value] = WireEncoder::encode(null);
        expect($value)->toBeNull();
    });

    it('keeps the empty string', function () {
        expect(WireEncoder::encode('')[0])->toBe('');
    });

    it('returns a tree for arrays and objects', function () {
        [$tree, $id] = WireEncoder::encode((object) ['id' => 1]);

        expect($tree['ld']['t'])->toBe('o')
            ->and($id)->toBeString()->not->toBeEmpty();
    });

    it('clones scalars too when forced', function () {
        expect(WireEncoder::encode('hello', forceCloner: true)[0])->toBe(['ld' => 'hello'])
            ->and(WireEncoder::encode('a')[1])->not->toBe(WireEncoder::encode('a')[1]);
    });
});

final class DumperCasterSubject
{
    public int $secret = 1;
}

describe('WireEncoder::addCasters()', function () {
    it('applies registered casters to the tree', function () {
        WireEncoder::addCasters([DumperCasterSubject::class => fn () => ["\0+\0shown" => 2]]);

        expect(WireEncoder::encode(new DumperCasterSubject())[0]['ld']['k'])->toBe([['+shown', 2]]);
    });
});

describe('WireEncoder::encode()', function () {
    it('keeps scalars raw and turns anything else into a tree', function () {
        expect(WireEncoder::encode('hi')[0])->toBe('hi')
            ->and(WireEncoder::encode(null)[0])->toBeNull()
            ->and(WireEncoder::encode(['a' => 1.5])[0])->toBe(['ld' => ['t' => 'a', 'n' => 1, 'k' => [['a', ['t' => 'f', 'v' => '1.5']]]]]);
    });

    it('truncates strings above max_string and allows unlimited with -1', function () {
        $big = str_repeat('a', WireEncoder::DEFAULT_MAX_STRING + 25);

        [$tree] = WireEncoder::encode($big);
        expect($tree['ld']['t'])->toBe('s')
            ->and(strlen($tree['ld']['v']))->toBe(WireEncoder::DEFAULT_MAX_STRING)
            ->and($tree['ld']['cut'])->toBe(25);

        [$nested] = WireEncoder::encode(['body' => $big]);
        expect($nested['ld']['k'][0][1]['cut'])->toBe(25);

        WireEncoder::setMaxString(-1);

        try {
            expect(WireEncoder::encode($big)[0])->toBe($big);
        } finally {
            WireEncoder::setMaxString(null);
        }
    });

    it('respects max_items when cloning large arrays', function () {
        WireEncoder::setMaxItems(5);

        try {
            [$tree] = WireEncoder::encode(['items' => range(1, 20)]);
            expect($tree['ld']['k'][0][1]['cut'])->toBe(15);
        } finally {
            WireEncoder::setMaxItems(null);
        }
    });
});
