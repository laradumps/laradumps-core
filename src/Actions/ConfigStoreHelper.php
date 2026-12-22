<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final class ConfigStoreHelper
{
    public static function locate(?string $startDir = null): string
    {
        $directory = $startDir ?? getcwd();

        if ($directory !== false) {
            $resolved  = realpath($directory);
            $directory = rtrim($resolved !== false ? $resolved : $directory, DIRECTORY_SEPARATOR);

            $found = self::walkUp($directory);

            if ($found !== null) {
                return $found;
            }
        }

        return appBasePath() . 'laradumps.yaml';
    }

    private static function walkUp(string $directory): ?string
    {
        while (@is_dir($directory)) {
            $candidate = $directory . DIRECTORY_SEPARATOR . 'laradumps.yaml';

            if (file_exists($candidate)) {
                return $candidate;
            }

            $parent = dirname($directory);

            if (file_exists($directory . DIRECTORY_SEPARATOR . 'composer.json') || $parent === $directory) {
                break;
            }

            $directory = $parent;
        }

        return null;
    }

    /** @return ?array{data: array<mixed>, legacy: bool} */
    public static function readCache(?string $cacheFile, ?array $stat): ?array
    {
        if ($cacheFile === null || $stat === null || $stat['mtime'] === false || $stat['size'] === false || !is_file($cacheFile)) {
            return null;
        }

        $raw    = @file_get_contents($cacheFile);
        $cached = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($cached) || !is_array($cached['data'] ?? null)) {
            return null;
        }

        if (($cached['mtime'] ?? null) !== $stat['mtime'] || ($cached['size'] ?? null) !== $stat['size']) {
            return null;
        }

        return [
            'data'   => $cached['data'],
            'legacy' => boolval($cached['legacy'] ?? false),
        ];
    }

    /** @param array<mixed> $data */
    public static function writeCache(?string $cacheFile, ?array $stat, bool $legacy, array $data): void
    {
        if ($cacheFile === null || $stat === null || $stat['mtime'] === false || $stat['size'] === false) {
            return;
        }

        @file_put_contents(
            $cacheFile,
            (string) json_encode([
                'mtime'  => $stat['mtime'],
                'size'   => $stat['size'],
                'legacy' => $legacy,
                'data'   => $data,
            ]),
            LOCK_EX
        );
    }

    /** @return array<mixed> */
    public static function parseYaml(?string $yaml): array
    {
        if ($yaml === null) {
            return [];
        }

        try {
            return (array) Yaml::parse($yaml);
        } catch (ParseException) {
            return [];
        }
    }

    /**
     * @param  array<mixed>  $expected
     * @param  array<mixed>  $actual
     * @return list<string>
     */
    public static function diffKeys(array $expected, array $actual, string $prefix = ''): array
    {
        $diffs = [];

        foreach ($expected as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;

            if (!array_key_exists($key, $actual)) {
                $diffs[] = $path;

                continue;
            }

            if (is_array($value) && !array_is_list($value) && is_array($actual[$key])) {
                $diffs = [...$diffs, ...self::diffKeys($value, $actual[$key], $path)];
            }
        }

        return $diffs;
    }

    /**
     * @param  array<mixed>  $defaults
     * @param  array<mixed>  $current
     * @return array<mixed>
     */
    public static function reconcile(array $defaults, array $current): array
    {
        $result = [];

        foreach ($defaults as $key => $defaultValue) {
            if (!array_key_exists($key, $current)) {
                $result[$key] = $defaultValue;

                continue;
            }

            $result[$key] = (is_array($defaultValue) && !array_is_list($defaultValue) && is_array($current[$key]))
                ? self::reconcile($defaultValue, $current[$key])
                : $current[$key];
        }

        return $result;
    }

    /**
     * Lens plugins save their switch in `lens.observers`, and no default lists them.
     *
     * @param  array<mixed>  $config
     * @param  array<mixed>  $current
     * @return array<mixed>
     */
    public static function keepLensPlugins(array $config, array $current): array
    {
        $lens     = (array) ($config['lens'] ?? []);
        $saved    = (array) ($current['lens'] ?? []);
        $switches = array_filter((array) ($saved['observers'] ?? []), is_bool(...));

        return $lens === [] || $switches === []
            ? $config
            : self::setNested($config, ['lens', 'observers'], (array) ($lens['observers'] ?? []) + $switches);
    }

    /**
     * @param  array<mixed>  $content
     * @param  non-empty-list<string>  $keys
     * @return array<mixed>
     */
    public static function setNested(array $content, array $keys, mixed $value): array
    {
        $head = array_shift($keys);

        if ($keys === []) {
            $content[$head] = $value;

            return $content;
        }

        $branch         = is_array($content[$head] ?? null) ? $content[$head] : [];
        $content[$head] = self::setNested($branch, $keys, $value);

        return $content;
    }
}
