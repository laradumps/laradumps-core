<?php

use LaraDumps\LaraDumpsCore\Payloads\TablePayload;
use PHPUnit\Framework\TestCase;

uses(TestCase::class);

describe('TablePayload', function () {
    it('builds a grid with one cell per column', function () {
        $content = (new TablePayload([['name' => 'Luan', 'age' => 35]]))->content();

        expect($content['columns'])->toBe(['name', 'age'])
            ->and($content['rows'])->toBe([['Luan', 35]]);
    });

    it('keeps every row and fills columns that only later rows have', function () {
        $content = (new TablePayload([['a' => 1], ['a' => 2, 'b' => 3]]))->content();

        expect($content['columns'])->toBe(['a', 'b'])
            ->and($content['rows'])->toBe([[1, null], [2, 3]]);
    });

    it('keeps value types: scalars raw, arrays as trees', function () {
        $row = (new TablePayload([['active' => true, 'tags' => ['a']]]))->content()['rows'][0];

        expect($row[0])->toBeTrue()
            ->and($row[1])->toBe(['ld' => ['t' => 'a', 'n' => 1, 'k' => [[0, 'a']]]]);
    });

    it('casts object rows and collections', function () {
        $content = (new TablePayload([(object) ['id' => 1, 'name' => 'test']]))->content();

        expect($content['columns'])->toBe(['id', 'name']);
    });

    it('names the table', function () {
        expect((new TablePayload([]))->content()['name'])->toBe('Table')
            ->and((new TablePayload([], 'Orders'))->content()['name'])->toBe('Orders')
            ->and((new TablePayload([], 'Orders'))->label())->toBe('Orders');
    });

    it('builds key/value pairs without columns', function () {
        $content = TablePayload::pairs(['Status' => 200, 'Data' => ['x' => 1]], 'Response')->content();

        expect($content['type'] ?? null)->toBeNull()
            ->and($content['columns'])->toBe([])
            ->and($content['rows'][0])->toBe(['Status', 200])
            ->and($content['rows'][1][1])->toHaveKey('ld');
    });
});
