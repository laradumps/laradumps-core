<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class ConfigMigration
{
    public const int VERSION = 4;

    public const array LENS_OBSERVERS = ['gate', 'cache', 'commands', 'scheduled_commands', 'livewire'];

    public const array DROPPED_OBSERVERS = ['queries', 'slow_queries', 'http', 'brain'];

    public static function isLegacy(array $config): bool
    {
        return $config !== [] && !isset($config['version']);
    }

    public static function isOutdated(array $config): bool
    {
        return isset($config['version']) && $config['version'] < self::VERSION;
    }

    public static function hasLegacyLensObservers(array $config): bool
    {
        if (!isset($config['observers']) || !is_array($config['observers'])) {
            return false;
        }

        foreach (self::LENS_OBSERVERS as $name) {
            if (array_key_exists($name, $config['observers'])) {
                return true;
            }
        }

        return false;
    }

    public static function hasDroppedObservers(array $config): bool
    {
        if (!isset($config['observers']) || !is_array($config['observers'])) {
            return false;
        }

        return array_intersect(self::DROPPED_OBSERVERS, array_keys($config['observers'])) !== [];
    }

    public static function needsMigration(array $config): bool
    {
        return self::isLegacy($config) || self::isOutdated($config) || array_key_exists('observers', $config) || self::hasLegacyLensObservers($config) || self::hasDroppedObservers($config);
    }

    /** @return list<string> */
    public static function describe(array $config): array
    {
        return ConfigMigrationDescriber::describe($config);
    }

    public static function migrate(array $config): array
    {
        if (!self::needsMigration($config)) {
            return $config;
        }

        $wasBelowV4 = self::isLegacy($config) || self::isOutdated($config);
        $threshold  = self::slowThreshold($config);

        if (self::isLegacy($config)) {
            $config = ConfigLegacyMigration::migrateLegacy($config);
        }

        $config = self::migrateLensObservers($config, $threshold);
        $config = self::migrateAppObservers($config);

        if ($wasBelowV4) {
            $config = self::migrateOfficialPlugins($config);
        }

        $config['version'] = self::VERSION;
        $first             = array_intersect(['version', 'app', 'project', 'ui'], array_keys($config));

        return array_replace(array_fill_keys($first, null), $config);
    }

    public static function slowThreshold(array $config): ?int
    {
        $node = $config['slow_queries'] ?? ($config['observers']['slow_queries'] ?? null);
        $ms   = is_array($node) ? ($node['threshold_in_ms'] ?? null) : null;

        return is_numeric($ms) && $ms > 0 ? (int) $ms : null;
    }

    private static function migrateLensObservers(array $config, ?int $threshold): array
    {
        foreach (self::LENS_OBSERVERS as $name) {
            $config = self::migrateSingleLensObserver($config, $name);
        }

        foreach (self::DROPPED_OBSERVERS as $name) {
            unset($config['observers'][$name]);
        }

        if ($threshold !== null) {
            $config['lens'] = is_array($config['lens'] ?? null) ? $config['lens'] : [];
            $config['lens']['slow_query_ms'] ??= $threshold;
        }

        return $config;
    }

    private static function migrateSingleLensObserver(array $config, string $name): array
    {
        [$found, $value] = ConfigLegacyMigration::pull($config, 'observers.' . $name);

        if (!$found) {
            return $config;
        }

        $lens          = is_array($config['lens'] ?? null) ? $config['lens'] : [];
        $lensObservers = is_array($lens['observers'] ?? null) ? $lens['observers'] : [];

        if (!array_key_exists($name, $lensObservers)) {
            $lensObservers[$name] = (bool) (is_array($value) ? ($value['enabled'] ?? false) : $value);
        }

        $lens['observers'] = $lensObservers;
        $config['lens']    = $lens;

        return $config;
    }

    private static function migrateAppObservers(array $config): array
    {
        [$found, $inTesting] = ConfigLegacyMigration::pull($config, 'observers.in_testing');

        if ($found) {
            ConfigLegacyMigration::put($config, 'app.in_testing', $inTesting);
        }

        if (is_array($config['observers'] ?? null) && $config['observers'] !== []) {
            $app              = is_array($config['app'] ?? null) ? $config['app'] : [];
            $app['observers'] = array_replace($config['observers'], is_array($app['observers'] ?? null) ? $app['observers'] : []);
            $config['app']    = $app;
        }

        unset($config['observers']);

        return $config;
    }

    private static function migrateOfficialPlugins(array $config): array
    {
        $app                   = is_array($config['app'] ?? null) ? $config['app'] : [];
        $appObservers          = is_array($app['observers'] ?? null) ? $app['observers'] : [];
        $appObservers['brain'] = true;
        $app['observers']      = $appObservers;
        $config['app']         = $app;

        $lens                      = is_array($config['lens'] ?? null) ? $config['lens'] : [];
        $lensObservers             = is_array($lens['observers'] ?? null) ? $lens['observers'] : [];
        $lensObservers['livewire'] = true;
        $lens['observers']         = $lensObservers;
        $config['lens']            = $lens;

        return $config;
    }
}
