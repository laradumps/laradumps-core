<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

class VariableParser
{
    private const int MAX_SITES = 512;

    /** @var array<string, list<array{name: string, line: int}>> */
    private static array $sites = [];

    private static ?string $tokensKey = null;

    /** @var list<array{int, string, int}|string> */
    private static array $tokens = [];

    /**
     * @return list<array{name: string, line: int}>
     */
    public static function parse(string $file, int $callLine, int $argCount): array
    {
        $mtime = is_file($file) && is_readable($file) ? filemtime($file) : false;

        if ($mtime === false) {
            return self::fallback($argCount, $callLine);
        }

        $site = $file . ':' . $mtime . ':' . $callLine . ':' . $argCount;

        if (isset(self::$sites[$site])) {
            return self::$sites[$site];
        }

        $tokens = self::tokens($file, $mtime);

        if ($tokens === null) {
            return self::fallback($argCount, $callLine);
        }

        if (count(self::$sites) >= self::MAX_SITES) {
            self::$sites = [];
        }

        return self::$sites[$site] = self::resolve($tokens, $callLine, $argCount);
    }

    /**
     * @return ?list<array{int, string, int}|string>
     */
    private static function tokens(string $file, int $mtime): ?array
    {
        $key = $file . ':' . $mtime;

        if (self::$tokensKey !== $key) {
            $source = file_get_contents($file);

            if ($source === false) {
                return null;
            }

            /** @var list<array{int, string, int}|string> $parsed */
            $parsed          = token_get_all($source);
            self::$tokens    = $parsed;
            self::$tokensKey = $key;
        }

        return self::$tokens;
    }

    /**
     * @param  list<array{int, string, int}|string>  $tokens
     * @return list<array{name: string, line: int}>
     */
    private static function resolve(array $tokens, int $callLine, int $argCount): array
    {
        $argNames = TokenArgumentScanner::extractArgNames($tokens, $callLine, $argCount);
        $result   = [];

        foreach ($argNames as $i => $name) {
            $line = $name !== null && preg_match('/^\$\w+$/', $name) === 1
                ? TokenDeclarationLocator::findDeclarationLine($tokens, ltrim($name, '$'), $callLine)
                : $callLine;

            $result[] = [
                'name' => $name ?? 'arg' . $i,
                'line' => $line,
            ];
        }

        return $result === [] ? self::fallback($argCount, $callLine) : $result;
    }

    /**
     * @return list<array{name: string, line: int}>
     */
    private static function fallback(int $argCount, int $callLine): array
    {
        $result = [];

        for ($i = 0; $i < $argCount; $i++) {
            $result[] = ['name' => 'arg' . $i, 'line' => $callLine];
        }

        return $result;
    }
}
