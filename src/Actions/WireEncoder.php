<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

use LaraDumps\LaraDumpsCore\Support\Uuid;
use Symfony\Component\VarDumper\Cloner\VarCloner;

class WireEncoder
{
    public const DEFAULT_MAX_ITEMS = 2500;

    public const DEFAULT_MAX_STRING = 50000;

    /** @var array<string, callable> */
    private static array $casters = [];

    private static ?int $maxItems = null;

    private static ?int $maxString = null;

    /** @api
     * @param array<string, callable> $casters */
    public static function addCasters(array $casters): void
    {
        self::$casters = [...self::$casters, ...$casters];
    }

    /** @api */
    public static function setMaxItems(?int $maxItems): void
    {
        self::$maxItems = $maxItems;
    }

    /** @api */
    public static function setMaxString(?int $maxString): void
    {
        self::$maxString = $maxString;
    }

    private static function maxItems(): int
    {
        if (self::$maxItems !== null) {
            return self::$maxItems;
        }

        $configured = Config::get('ui.max_items', self::DEFAULT_MAX_ITEMS);

        return is_int($configured) ? $configured : self::DEFAULT_MAX_ITEMS;
    }

    private static function maxString(): int
    {
        if (self::$maxString !== null) {
            return self::$maxString;
        }

        $configured = Config::get('ui.max_string', self::DEFAULT_MAX_STRING);

        return is_int($configured) ? $configured : self::DEFAULT_MAX_STRING;
    }

    /**
     * A value for the wire (contract v5): scalars stay raw, anything else becomes a DumpTree {ld: node}.
     * The id is kept for the payloads that still send [value, id] pairs.
     *
     * @return array{0: mixed, 1: string}
     */
    public static function encode(mixed $value, bool $forceCloner = false): array
    {
        $id                 = Uuid::v4();
        $maxString          = self::maxString();
        $exceedsStringLimit = is_string($value) && $maxString >= 0 && strlen($value) > $maxString;

        if (!$forceCloner && !$exceedsStringLimit && (is_null($value) || is_string($value) || is_int($value) || is_bool($value))) {
            return [$value, $id];
        }

        $cloner = new VarCloner();
        $cloner->setMaxItems(self::maxItems());
        $cloner->setMaxString($maxString);
        $cloner->addCasters(self::$casters);

        return [DumpTree::from($cloner->cloneVar($value)), $id];
    }
}
