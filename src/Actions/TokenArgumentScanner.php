<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class TokenArgumentScanner
{
    private const int MAX_EXPRESSION = 60;

    /**
     * @param  list<array{int, string, int}|string>  $tokens
     * @return list<?string>
     */
    public static function extractArgNames(array $tokens, int $callLine, int $argCount): array
    {
        $dsStart = self::findCallParenOpen($tokens, $callLine);

        if ($dsStart === null) {
            return array_fill(0, $argCount, null);
        }

        return self::extractArgsFromParens($tokens, $dsStart, $argCount);
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findCallParenOpen(array $tokens, int $callLine): ?int
    {
        $count       = count($tokens);
        $currentLine = 1;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];

            if (is_array($token)) {
                $currentLine = $token[2];
            }

            if (self::isDsCallToken($token, $currentLine, $callLine)) {
                $j = TokenDeclarationLocator::skipWhitespace($tokens, $i + 1, $count);

                if (isset($tokens[$j]) && $tokens[$j] === '(') {
                    return $j;
                }
            }
        }

        return null;
    }

    /** @param array{int, string, int}|string $token */
    private static function isDsCallToken(array|string $token, int $currentLine, int $callLine): bool
    {
        return is_array($token)
            && $token[0] === T_STRING
            && in_array($token[1], ['ds', 'dsd', 'dsq'], true)
            && $currentLine === $callLine;
    }

    /**
     * @param  list<array{int, string, int}|string>  $tokens
     * @return list<?string>
     */
    private static function extractArgsFromParens(array $tokens, int $parenOpen, int $argCount): array
    {
        $names     = [];
        $depth     = 0;
        $count     = count($tokens);
        $argTokens = [];

        for ($i = $parenOpen; $i < $count; $i++) {
            $token = $tokens[$i];
            $depth += self::parenDelta($token);

            if ($depth === 0) {
                $names[] = self::resolveArgName($argTokens);

                break;
            }

            if ($token === ',' && $depth === 1) {
                $names[]   = self::resolveArgName($argTokens);
                $argTokens = [];

                continue;
            }

            if ($token !== '(' || $depth !== 1) {
                $argTokens[] = $token;
            }
        }

        return array_slice(array_pad($names, $argCount, null), 0, $argCount);
    }

    /** @param array{int, string, int}|string $token */
    private static function parenDelta(array|string $token): int
    {
        return match ($token) {
            '('     => 1,
            ')'     => -1,
            default => 0,
        };
    }

    /** @param list<array{int, string, int}|string> $argTokens */
    private static function resolveArgName(array $argTokens): ?string
    {
        $significant = array_values(array_filter(
            $argTokens,
            fn (array|string $t): bool => !is_array($t) || $t[0] !== T_WHITESPACE
        ));

        if ($significant === [] || self::isLiteral($significant)) {
            return null;
        }

        if (count($significant) === 1 && is_array($significant[0]) && $significant[0][0] === T_VARIABLE) {
            return $significant[0][1];
        }

        $text = trim((string) preg_replace('/\s+/', ' ', implode('', array_map(
            fn (array|string $t): string => is_array($t) ? $t[1] : $t,
            $argTokens
        ))));

        return mb_strlen($text) > self::MAX_EXPRESSION
            ? mb_substr($text, 0, self::MAX_EXPRESSION - 1) . '…'
            : $text;
    }

    /** @param list<array{int, string, int}|string> $significant */
    private static function isLiteral(array $significant): bool
    {
        if ($significant[0] === '-' && count($significant) === 2) {
            $significant = [$significant[1]];
        }

        if (count($significant) !== 1 || !is_array($significant[0])) {
            return false;
        }

        [$id, $text] = $significant[0];

        return in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER], true)
            || in_array(strtolower($text), ['true', 'false', 'null'], true);
    }
}
