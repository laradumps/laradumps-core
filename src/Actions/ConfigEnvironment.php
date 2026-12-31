<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

final class ConfigEnvironment
{
    /** @return array{wsl?: string, workdir?: string} */
    public static function detectedProject(): array
    {
        $project = [];
        $distro  = getenv('WSL_DISTRO_NAME');

        if (is_string($distro) && $distro !== '') {
            $project['wsl'] = 'wsl+' . $distro . '/';
        }

        if (is_file('/.dockerenv')) {
            $project['workdir'] = '/var/www/html/';
        }

        return $project;
    }

    public static function envOverride(string $key): mixed
    {
        $name = match ($key) {
            'project.path' => 'LARADUMPS_PROJECT_PATH',
            'lens.enabled' => 'LARADUMPS_LENS',
            default        => null,
        };

        $value = $name !== null ? self::readEnv($name) : null;

        if ($value === null) {
            return null;
        }

        return $key === 'lens.enabled' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $value;
    }

    private static function readEnv(string $name): ?string
    {
        $value = getenv($name);

        if (!is_string($value) || $value === '') {
            $fallback = $_ENV[$name] ?? $_SERVER[$name] ?? null;
            $value    = is_string($fallback) ? $fallback : '';
        }

        return $value === '' ? null : $value;
    }

    public static function ignoreInGit(string $configFilePath, string $entry): void
    {
        $gitignore = dirname($configFilePath) . DIRECTORY_SEPARATOR . '.gitignore';

        if (!file_exists($gitignore)) {
            return;
        }

        $content  = (string) file_get_contents($gitignore);
        $rawLines = preg_split('/\R/', $content);
        $lines    = array_map(trim(...), is_array($rawLines) ? $rawLines : []);

        if (array_intersect([$entry, '/' . $entry], $lines) !== []) {
            return;
        }

        file_put_contents($gitignore, ($content === '' || str_ends_with($content, "\n") ? '' : "\n") . $entry . "\n", FILE_APPEND);
    }
}
