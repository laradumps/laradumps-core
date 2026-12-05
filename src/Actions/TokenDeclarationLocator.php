<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class TokenDeclarationLocator
{
    /** @param list<array{int, string, int}|string> $tokens */
    public static function findDeclarationLine(array $tokens, string $varName, int $callLine): int
    {
        $varToken = '$' . $varName;
        $lastLine = $callLine;
        $count    = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (!is_array($token)) {
                continue;
            }

            if ($token[2] >= $callLine) {
                break;
            }

            if ($token[0] === T_VARIABLE && $token[1] === $varToken && self::isAssignmentAt($tokens, $i + 1, $count)) {
                $lastLine = $token[2];
            }
        }

        return $lastLine;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    public static function skipWhitespace(array $tokens, int $index, int $count): int
    {
        while ($index < $count && is_array($tokens[$index]) && $tokens[$index][0] === T_WHITESPACE) {
            $index++;
        }

        return $index;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function isAssignmentAt(array $tokens, int $index, int $count): bool
    {
        $j = self::skipWhitespace($tokens, $index, $count);

        return isset($tokens[$j]) && $tokens[$j] === '=' && ($tokens[$j + 1] ?? null) !== '=';
    }
}
