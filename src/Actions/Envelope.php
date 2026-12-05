<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

/**
 * Wire contract v5 (the app reads it in src/shared/contract.ts): items from
 * Payload::toArray() inside one frame. What every item shares goes once on the frame: the project always, and
 * `trace`, `job` and `ctx` when all items carry the same value (one buffered request), so the app reuses them.
 */
final class Envelope
{
    public const int VERSION = 5;

    public const string CLIENT = 'laradumps-core';

    private const array SHARED = ['trace', 'job', 'ctx'];

    /** @param array<array<mixed>> $items */
    public static function frame(array $items, string $client = self::CLIENT): array
    {
        $items = array_values($items);
        $frame = ['v' => self::VERSION, 'client' => $client, 'project' => self::project()];

        foreach (self::SHARED as $key) {
            $values = array_map(fn (array $item) => $item[$key] ?? null, $items);

            if ($values !== [] && $values[0] !== null && count(array_unique(array_map(serialize(...), $values))) === 1) {
                $frame[$key] = $values[0];
                $items       = array_map(function (array $item) use ($key): array {
                    unset($item[$key]);

                    return $item;
                }, $items);
            }
        }

        return $frame + ['items' => $items];
    }

    /** What the app needs to open files of this project: path, workdir, wsl, separator. */
    public static function project(): array
    {
        return array_filter([
            'path'      => Config::get('project.path'),
            'workdir'   => Config::get('project.workdir'),
            'wsl'       => Config::get('project.wsl'),
            'separator' => DIRECTORY_SEPARATOR,
            'php'       => PHP_VERSION,
        ], fn (mixed $value): bool => is_string($value) && $value !== '');
    }
}
