<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

/** @api */
final class Redact
{
    public const string REDACTED = '[redacted]';

    /** @var list<string> */
    public const array DEFAULT_KEYS = ['password', 'token', 'authorization', 'secret', 'cookie', 'api_key', 'api-key', 'apikey', 'access_key', 'private_key', 'app_key', 'passwd', 'credential'];

    private const string JSON_PAIR = '/(\\\\?"([^"\\\\<>]+)\\\\?"\s*:\s*)(\\\\?")(?:[^"\\\\]|\\\\[^"])*(\\\\?")/';

    /** @var list<string> */
    private readonly array $needles;

    /** @var array<string, true> */
    private array $found = [];

    private int $total = 0;

    /**
     * @param  list<string>  $extraKeys
     * @return array{value: mixed, count: int, keys: list<string>}
     */
    public static function apply(mixed $input, array $extraKeys = []): array
    {
        $redact = new self($extraKeys);
        $value  = $redact->walk($input);
        $keys   = array_keys($redact->found);
        sort($keys, SORT_STRING);

        return [
            'value' => $value,
            'count' => $redact->total,
            'keys'  => $keys,
        ];
    }

    /** @param list<string> $extraKeys */
    private function __construct(array $extraKeys)
    {
        $needles = self::DEFAULT_KEYS;

        foreach ($extraKeys as $key) {
            $key = strtolower(trim($key));

            if ($key !== '') {
                $needles[] = $key;
            }
        }

        $this->needles = $needles;
    }

    private function hit(string $name): bool
    {
        $lower = strtolower($name);

        foreach ($this->needles as $needle) {
            if (str_contains($lower, $needle)) {
                $this->found[$lower] = true;
                $this->total++;

                return true;
            }
        }

        return false;
    }

    private function walk(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->text($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        if ($this->isDumpTreeHash($value)) {
            return $this->walkDumpTree($value);
        }

        if (array_is_list($value)) {
            return array_map($this->walk(...), $value);
        }

        $out = [];

        foreach ($value as $key => $item) {
            $out[$key] = $this->hit((string) $key) ? self::REDACTED : $this->walk($item);
        }

        return $out;
    }

    /** @param array<mixed> $value */
    private function isDumpTreeHash(array $value): bool
    {
        return in_array($value['t'] ?? null, ['a', 'o'], true) && is_array($value['k'] ?? null);
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function walkDumpTree(array $value): array
    {
        $object     = $value['t'] === 'o';
        $pairs      = is_array($value['k'] ?? null) ? $value['k'] : [];
        $value['k'] = array_map(fn (mixed $pair): mixed => $this->walkDumpPair($pair, $object), $pairs);

        return $value;
    }

    private function walkDumpPair(mixed $pair, bool $object): mixed
    {
        if (!is_array($pair) || count($pair) !== 2 || !is_scalar($pair[0])) {
            return $pair;
        }

        $name = $object ? ltrim((string) $pair[0], '+#-~') : (string) $pair[0];

        return [$pair[0], $this->hit($name) ? self::REDACTED : $this->walk($pair[1])];
    }

    private function text(string $value): string
    {
        if (str_contains($value, 'class=sf-dump')) {
            $value = RedactTextParser::dumpHtml($value, $this->hit(...));
        }

        if (str_contains($value, "' => ")) {
            $value = RedactTextParser::phpExport($value, $this->hit(...));
        }

        $value = $this->scan(self::JSON_PAIR, $value, fn (array $m): string => $m[1] . $m[3] . self::REDACTED . $m[4], 2);
        $value = $this->scan('/^([ \t]*)([A-Za-z0-9_-]+)([ \t]*:[ \t]*)(\S.*)$/m', $value, fn (array $m): string => $m[1] . $m[2] . $m[3] . self::REDACTED, 2);

        return $this->scan('/(^|[?&;\s])([^=&#\s"\'<>?;]+)=([^&#\s"\'<>]*)/', $value, fn (array $m): string => $m[1] . $m[2] . '=' . self::REDACTED, 2);
    }

    /** @param callable(array<int, string>): string $mask */
    private function scan(string $pattern, string $value, callable $mask, int $keyGroup): string
    {
        $out = preg_replace_callback($pattern, fn (array $m): string => $this->hit($m[$keyGroup]) ? $mask($m) : $m[0], $value);

        if (!is_string($out)) {
            $this->total++;

            return self::REDACTED;
        }

        return $out;
    }
}
