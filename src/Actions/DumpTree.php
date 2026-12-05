<?php

namespace LaraDumps\LaraDumpsCore\Actions;

use Symfony\Component\VarDumper\Cloner\{Cursor, Data, DumperInterface};

/**
 * Compact JSON tree of a cloned value: the wire form of a dump (contract v5), rendered by the app and Lens. Limits are the cloner's (2500 items).
 * Node: null|bool|int|string, or {t: f float | c const | s cut/binary string | a array | o object | r resource,
 * v, c class, n count, id object handle, ref seen before, cut omitted items, bin, k: [[key, node], ...]}.
 * Object keys carry visibility: +public, #protected, -private, ~virtual.
 */
final class DumpTree implements DumperInterface
{
    /** @var list<array{t: string, c?: string|int|null, n?: string|int|null, id?: int, ref?: int, cut?: int, k?: list<array{0: string|int|null, 1: mixed}>}> */
    private array $stack = [];

    private mixed $root = null;

    /** @return array{ld: mixed} */
    public static function from(Data $data): array
    {
        $tree = new self();
        $data->dump($tree);

        return ['ld' => $tree->root];
    }

    public function dumpScalar(Cursor $cursor, string $type, string|int|float|bool|null $value): void
    {
        $this->add($cursor, match (true) {
            is_float($value)    => ['t' => 'f', 'v' => $this->float($value)],
            $type === 'default' => ['t' => 'c', 'v' => (string) $value],
            default             => $value,
        });
    }

    public function dumpString(Cursor $cursor, string $str, bool $bin, int $cut): void
    {
        $this->add($cursor, ($bin || $cut > 0) ? array_filter([
            't'   => 's',
            'v'   => $bin ? mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1') : $str,
            'bin' => $bin ? 1 : 0,
            'cut' => $cut,
        ], fn (mixed $v): bool => $v !== 0) : $str);
    }

    public function enterHash(Cursor $cursor, int $type, string|int|null $class, bool $hasChild): void
    {
        $node = match ($type) {
            Cursor::HASH_OBJECT   => ['t' => 'o', 'c' => $class],
            Cursor::HASH_RESOURCE => ['t' => 'r', 'c' => $class],
            default               => ['t' => 'a', 'n' => $class],
        };

        if ($type === Cursor::HASH_OBJECT && $cursor->softRefHandle !== 0) {
            $node['id'] = $cursor->softRefHandle;
        }

        // Data skips the children of an object it already dumped higher up (recursion or shared instance).
        if ($cursor->softRefTo !== 0 && $cursor->refIndex === 0) {
            $node['ref'] = 1;
        }

        $this->stack[] = $node;
    }

    public function leaveHash(Cursor $cursor, int $type, string|int|null $class, bool $hasChild, int $cut): void
    {
        $node = array_pop($this->stack);

        if ($cut !== 0) {
            $node['cut'] = $cut;
        }

        $this->add($cursor, $node);
    }

    private function add(Cursor $cursor, mixed $node): void
    {
        $top = count($this->stack) - 1;

        if ($top < 0) {
            $this->root = $node;

            return;
        }

        $this->stack[$top]['k'][] = [$this->key($cursor, $this->stack[$top]['t']), $node];
    }

    private function key(Cursor $cursor, string $parent): string|int|null
    {
        $key = $cursor->hashKey;

        if ($cursor->hashKeyIsBinary && is_string($key)) {
            $key = mb_convert_encoding($key, 'UTF-8', 'ISO-8859-1');
        }

        if ($parent === 'a') {
            return $key;
        }

        $key = (string) $key;

        if (!str_starts_with($key, "\0")) {
            return '+' . $key;
        }

        [, $scope, $name] = explode("\0", $key, 3) + [1 => '', 2 => ''];

        return match ($scope) {
            '~'     => '~' . $name,
            '+'     => '+' . $name,
            '*'     => '#' . $name,
            default => '-' . $name,
        };
    }

    private function float(float $value): string
    {
        if (!is_finite($value)) {
            return is_nan($value) ? 'NAN' : ($value > 0 ? 'INF' : '-INF');
        }

        $text = (string) $value;

        return preg_match('/[.eE]/', $text) === 1 ? $text : $text . '.0';
    }
}
