<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class RedactTextParser
{
    private const string DUMP_KEY = '/<span class=sf-dump-(?:key|public|protected|private)(?: [^>]*)?>([^<]*)<\/span>(?:" => |"?: )/';

    private const string DUMP_VALUE = '"<span class=sf-dump-str>[redacted]</span>"';

    /** @param callable(string): bool $hit */
    public static function dumpHtml(string $html, callable $hit): string
    {
        $lines = explode("\n", $html);
        $out   = [];
        $last  = count($lines) - 1;

        for ($i = 0; $i <= $last; $i++) {
            $match = self::matchedSensitiveKey($lines[$i], $hit);

            if ($match === null) {
                $out[] = $lines[$i];

                continue;
            }

            $start = $match[0][1] + strlen($match[0][0]);
            $end   = self::findDumpValueEnd($lines, $i, $last, substr($lines[$i], $start));
            $out[] = substr($lines[$i], 0, $start) . self::DUMP_VALUE;
            $i     = $end;
        }

        return implode("\n", $out);
    }

    /** @param callable(string): bool $hit */
    public static function phpExport(string $src, callable $hit): string
    {
        $out = '';
        $i   = 0;

        while (($q = strpos($src, "'", $i)) !== false) {
            $end = self::quoteEnd($src, $q);
            $out .= substr($src, $i, $end - $i);
            $i = $end;

            if (substr($src, $i, 4) !== ' => ' || !$hit(self::unescape($src, $q, $end))) {
                continue;
            }

            $out .= " => '" . Redact::REDACTED . "'";
            $i = self::phpValueEnd($src, $i + 4);
        }

        return $out . substr($src, $i);
    }

    /**
     * @param  callable(string): bool  $hit
     * @return ?array{0: array{0: string, 1: int}, 1: array{0: string, 1: int}}
     */
    private static function matchedSensitiveKey(string $line, callable $hit): ?array
    {
        if (preg_match(self::DUMP_KEY, $line, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return $hit($match[1][0]) ? $match : null;
    }

    /** @param list<string> $lines */
    private static function findDumpValueEnd(array $lines, int $i, int $last, string $rest): int
    {
        $end = $i;

        if (trim($rest) === '"""') {
            while ($end + 1 <= $last && trim($lines[$end]) !== '"""') {
                $end++;
            }

            return $end === $i ? $end + 1 : $end;
        }

        $depth = self::tagCount($rest, 'samp');

        while ($depth > 0 && $end + 1 <= $last) {
            $end++;
            $depth += self::tagCount($lines[$end], 'samp');
        }

        return $end;
    }

    private static function tagCount(string $text, string $tag): int
    {
        return substr_count($text, '<' . $tag) - substr_count($text, '</' . $tag . '>');
    }

    private static function unescape(string $src, int $q, int $end): string
    {
        $raw      = substr($src, $q + 1, max(0, $end - $q - 2));
        $replaced = preg_replace('/\\\\(.)/', '$1', $raw);

        return is_string($replaced) ? $replaced : $raw;
    }

    private static function quoteEnd(string $src, int $start): int
    {
        $len = strlen($src);

        for ($i = $start + 1; $i < $len; $i++) {
            if ($src[$i] === '\\') {
                $i++;
            } elseif ($src[$i] === "'") {
                return $i + 1;
            }
        }

        return $len;
    }

    private static function phpValueEnd(string $src, int $i): int
    {
        $len   = strlen($src);
        $depth = 0;

        while ($i < $len) {
            $c = $src[$i];

            if ($c === "'") {
                $i = self::quoteEnd($src, $i);

                continue;
            }

            $step = self::delimiterStep($c, $depth);

            if ($step === null) {
                return $i;
            }

            $depth += $step;
            $i++;
        }

        return $i;
    }

    private static function delimiterStep(string $char, int $depth): ?int
    {
        if ($char === '[' || $char === '(') {
            return 1;
        }

        if ($char === ']' || $char === ')') {
            return $depth === 0 ? null : -1;
        }

        if ($depth === 0 && ($char === ',' || $char === "\n")) {
            return null;
        }

        return 0;
    }
}
