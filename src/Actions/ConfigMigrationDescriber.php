<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class ConfigMigrationDescriber
{
    /** @return list<string> */
    public static function describe(array $config): array
    {
        $changes = [];

        $versionLine = self::describeVersion($config);

        if ($versionLine !== null) {
            $changes[] = $versionLine;
        }

        $changes = [...$changes, ...self::describeObservers($config)];

        $settings = self::droppedSettings($config);

        if ($settings !== []) {
            $changes[] = 'Removed settings ' . implode(', ', $settings) . ' (Lens has no equivalent)';
        }

        if (ConfigMigration::slowThreshold($config) !== null) {
            $changes[] = 'Copied slow_queries.threshold_in_ms to lens.slow_query_ms';
        }

        if ($versionLine !== null) {
            $changes[] = 'Enabled official Lens plugins (app.observers.brain, lens.observers.livewire)';
        }

        return $changes;
    }

    private static function describeVersion(array $config): ?string
    {
        if (ConfigMigration::isLegacy($config)) {
            return 'Upgraded format from v1 to v' . ConfigMigration::VERSION;
        }

        if (ConfigMigration::isOutdated($config)) {
            return 'Upgraded format from v' . $config['version'] . ' to v' . ConfigMigration::VERSION;
        }

        return null;
    }

    /** @return list<string> */
    private static function describeObservers(array $config): array
    {
        if (!isset($config['observers']) || !is_array($config['observers'])) {
            return [];
        }

        $changes   = [];
        $observers = $config['observers'];
        $moved     = array_values(array_filter(
            ConfigMigration::LENS_OBSERVERS,
            static fn (string $name): bool => array_key_exists($name, $observers)
        ));

        if ($moved !== []) {
            $changes[] = 'Moved ' . implode(', ', array_map(static fn (string $n): string => "observers.{$n}", $moved)) . ' to lens.observers.*';
        }

        $dropped = array_values(array_intersect(ConfigMigration::DROPPED_OBSERVERS, array_keys($observers)));

        if ($dropped !== []) {
            $changes[] = 'Removed ' . implode(', ', array_map(static fn (string $n): string => "observers.{$n}", $dropped)) . ' (Lens records them)';
        }

        $kept = array_diff(array_keys($observers), ConfigMigration::LENS_OBSERVERS, ConfigMigration::DROPPED_OBSERVERS, ['auto_invoke_app', 'enabled_in_testing']);

        if ($kept !== []) {
            $inTesting = in_array('in_testing', $kept, true) || array_key_exists('enabled_in_testing', $observers);
            $changes[] = 'Moved observers.* to app.observers.*' . ($inTesting ? ' and observers.in_testing to app.in_testing' : '');
        }

        return $changes;
    }

    /** @return list<string> */
    private static function droppedSettings(array $config): array
    {
        $paths = [];
        $obs   = is_array($config['observers'] ?? null) ? $config['observers'] : null;

        foreach (ConfigMigration::DROPPED_OBSERVERS as $name) {
            if (ConfigMigration::isLegacy($config)) {
                $paths[$name] = $config[$name] ?? null;
            }

            $paths['observers.' . $name] = $obs !== null ? ($obs[$name] ?? null) : null;
        }

        return self::nonEnabledKeys($paths);
    }

    /**
     * @param  array<string, mixed>  $paths
     * @return list<string>
     */
    private static function nonEnabledKeys(array $paths): array
    {
        $keys = [];

        foreach ($paths as $path => $node) {
            if (!is_array($node)) {
                continue;
            }

            foreach (array_keys($node) as $key) {
                if ($key !== 'enabled') {
                    $keys[] = $path . '.' . $key;
                }
            }
        }

        return $keys;
    }
}
