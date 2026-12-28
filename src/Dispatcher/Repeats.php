<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Dispatcher;

use LaraDumps\LaraDumpsCore\Actions\Config;

final class Repeats
{
    public const array TYPES = ['dump', 'json', 'table', 'model', 'log_application', 'trace'];

    public static function enabled(): bool
    {
        return Config::get('ui.group_repeats', true) !== false;
    }

    /** @param array<mixed> $item */
    public static function fingerprint(array $item): ?string
    {
        $type = $item['type'] ?? null;

        if (!in_array($type, self::TYPES, true)) {
            return null;
        }

        $body = $item['body'] ?? null;
        $path = $type === 'log_application' ? null : $item['snippet'] ?? null;

        if ($type === 'log_application' && is_array($body)) {
            $exception = is_array($body['exception'] ?? null) ? $body['exception'] : [];
            $body      = [$body['level'] ?? null, $body['message'] ?? null, $exception['class'] ?? null, $exception['file'] ?? null, $exception['line'] ?? null];
        }

        $json = json_encode([appBasePath(), $type, $item['src'] ?? null, $item['ui'] ?? null, $body, $path], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if (!is_string($json)) {
            return null;
        }

        return substr(hash('xxh128', (string) preg_replace('/sf-dump-\d+|#\d+/', '', $json)), 0, 16);
    }

    /**
     * @param list<array<mixed>> $items
     *
     * @return array{items: list<array<mixed>>, pending: array<string, array{item: array<mixed>, n: int, at: int}>}
     */
    public static function shrink(array $items): array
    {
        if (!self::enabled()) {
            return ['items' => $items, 'pending' => []];
        }

        $shrink  = RepeatStore::supported();
        $wire    = [];
        $pending = [];

        foreach ($items as $item) {
            [$item, $fp] = self::stamp($item);

            if (!self::isRepeat($fp, $shrink)) {
                $wire[] = $item;

                continue;
            }

            if (!isset($pending[$fp])) {
                $wire[] = $fp;
            }

            $pending[$fp] = ['item' => $pending[$fp]['item'] ?? $item, 'n' => ($pending[$fp]['n'] ?? 0) + 1, 'at' => self::at($item)];
        }

        $wire = array_map(fn (array|string $entry): array => is_string($entry) ? self::repeat($entry, $pending[$entry], self::id($pending[$entry]['item'], $entry)) : $entry, $wire);

        return ['items' => $wire, 'pending' => $pending];
    }

    /**
     * What the app answered: whether it groups repeats and which fingerprints it no longer knows.
     *
     * @param array<string, array{item: array<mixed>, n: int, at: int}> $pending
     *
     * @return list<array<mixed>>
     */
    public static function answer(?object $answer, array $pending): array
    {
        if (!$answer instanceof \stdClass || !self::enabled()) {
            return [];
        }

        RepeatStore::support(($answer->repeat ?? false) === true);

        $missing = is_array($answer->missing ?? null) ? $answer->missing : [];
        $resend  = [];

        foreach ($missing as $fp) {
            if (!is_string($fp) || !isset($pending[$fp])) {
                continue;
            }

            $resend[] = $pending[$fp]['item'];

            if ($pending[$fp]['n'] > 1) {
                $resend[] = self::repeat($fp, ['n' => $pending[$fp]['n'] - 1, 'at' => $pending[$fp]['at']], $fp . ':' . $pending[$fp]['n']);
            }
        }

        return $resend;
    }

    /**
     * @param array<mixed> $item
     *
     * @return array{0: array<mixed>, 1: ?string}
     */
    private static function stamp(array $item): array
    {
        $fp = self::fingerprint($item);

        return [$fp === null ? $item : $item + ['fp' => $fp], $fp];
    }

    /**
     * @param array{n: int, at: int} $repeat
     *
     * @return array<mixed>
     */
    private static function repeat(string $fp, array $repeat, string $id): array
    {
        return ['id' => $id, 'type' => 'repeat', 'at' => $repeat['at'], 'body' => ['fp' => $fp, 'n' => $repeat['n']]];
    }

    /** @param array<mixed> $item */
    private static function id(array $item, string $fp): string
    {
        return is_string($item['id'] ?? null) ? $item['id'] : $fp;
    }

    /** @param array<mixed> $item */
    private static function at(array $item): int
    {
        return is_int($item['at'] ?? null) ? $item['at'] : (int) round(microtime(true) * 1000);
    }

    /** @phpstan-assert-if-true string $fp */
    private static function isRepeat(?string $fp, bool $shrink): bool
    {
        if ($fp === null) {
            return false;
        }

        if ($shrink && RepeatStore::seen($fp)) {
            return true;
        }

        RepeatStore::remember($fp);

        return false;
    }
}
