<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class ConfigLegacyMigration
{
    private const array MOVES = [
        'app.primary_host'             => 'app.host',
        'app.secondary_host'           => 'app.fallback_host',
        'app.project_path'             => 'project.path',
        'app.workdir'                  => 'project.workdir',
        'app.wsl_config'               => 'project.wsl',
        'app.separator'                => 'project.separator',
        'config.sleep'                 => 'ui.sleep',
        'config.macos_auto_launch'     => 'ui.auto_launch',
        'config.grouped_dumps'         => 'ui.grouped_dumps',
        'config.color_in_screen'       => 'ui.color_in_screen',
        'observers.auto_invoke_app'    => 'ui.raise_app',
        'observers.enabled_in_testing' => 'observers.in_testing',
        'code_snippet'                 => 'ui.code_snippet',
    ];

    private const array WITH_SETTINGS = ['logs', 'profiler'];

    public static function migrateLegacy(array $config): array
    {
        foreach (self::MOVES as $from => $to) {
            [$found, $value] = self::pull($config, $from);

            if ($found) {
                self::put($config, $to, $value);
            }
        }

        foreach (self::WITH_SETTINGS as $name) {
            $config = self::mergeObserverSettings($config, $name);
        }

        foreach (ConfigMigration::DROPPED_OBSERVERS as $name) {
            unset($config[$name]);
        }

        if (($config['config'] ?? null) === []) {
            unset($config['config']);
        }

        return $config;
    }

    private static function mergeObserverSettings(array $config, string $name): array
    {
        $settings = is_array($config[$name] ?? null) ? $config[$name] : [];
        $toggle   = $config['observers'][$name] ?? null;
        unset($config[$name]);

        if (is_array($toggle) || ($toggle === null && $settings === [])) {
            return $config;
        }

        $config['observers'][$name] = ['enabled' => (bool) $toggle] + $settings;

        return $config;
    }

    /** @return array{0: bool, 1: mixed} */
    public static function pull(array &$config, string $path): array
    {
        $keys = explode('.', $path);
        $last = array_pop($keys);
        $node = &$config;

        foreach ($keys as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                return [false, null];
            }
            $node = &$node[$key];
        }

        if (!array_key_exists($last, $node)) {
            return [false, null];
        }

        $value = $node[$last];
        unset($node[$last]);

        return [true, $value];
    }

    public static function put(array &$config, string $path, mixed $value): void
    {
        $node = &$config;

        foreach (explode('.', $path) as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }

        $node = $value;
    }
}
