<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Actions;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class Config
{
    private static ?array $cachedContent = null;

    private static bool $sendInTests = false;

    private static ?string $loadedYaml = null;

    private static float $checkedAt = 0;

    private static bool $legacyOnDisk = false;

    private static string $configFilePath;

    /** @var array<int, array<string, mixed>> */
    private static array $registeredDefaults = [];

    private static function init(): void
    {
        if (!isset(self::$configFilePath)) {
            self::$configFilePath = self::locateConfigFile();
        }
    }

    private static function locateConfigFile(?string $startDir = null): string
    {
        return ConfigStoreHelper::locate($startDir);
    }

    private static function loadConfig(): array
    {
        self::init();
        self::invalidateIfChanged();

        if (self::$cachedContent !== null) {
            return self::$cachedContent;
        }

        $cacheFile = !runningInTest() ? self::cachePath() : null;
        $stat      = $cacheFile !== null && is_file(self::$configFilePath)
            ? ['mtime' => @filemtime(self::$configFilePath), 'size' => @filesize(self::$configFilePath)]
            : null;

        $cached = ConfigStoreHelper::readCache($cacheFile, $stat);

        if ($cached !== null) {
            self::$legacyOnDisk  = $cached['legacy'];
            self::$cachedContent = $cached['data'];
            self::$checkedAt     = microtime(true);

            return self::$cachedContent;
        }

        self::$loadedYaml    = self::readYaml();
        self::$checkedAt     = microtime(true);
        $parsed              = ConfigStoreHelper::parseYaml(self::$loadedYaml);
        self::$legacyOnDisk  = ConfigMigration::needsMigration($parsed);
        self::$cachedContent = ConfigMigration::migrate($parsed);

        ConfigStoreHelper::writeCache($cacheFile, $stat, self::$legacyOnDisk, self::$cachedContent);

        return self::$cachedContent;
    }

    private static function invalidateIfChanged(): void
    {
        if (self::$cachedContent === null || microtime(true) - self::$checkedAt < 1) {
            return;
        }

        self::$checkedAt = microtime(true);

        if (self::readYaml() !== self::$loadedYaml) {
            self::$cachedContent = null;
        }
    }

    private static function cachePath(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'laradumps-config-' . sha1(self::$configFilePath) . '.json';
    }

    private static function readYaml(): ?string
    {
        $yaml = file_exists(self::$configFilePath) ? file_get_contents(self::$configFilePath) : false;

        return $yaml === false ? null : $yaml;
    }

    private static function saveConfig(array $content): void
    {
        self::init();
        self::$cachedContent = $content;

        if (self::$legacyOnDisk && file_exists(self::$configFilePath)) {
            copy(self::$configFilePath, self::backupPath());
            self::ignoreInGit('laradumps.yaml.bak');
            self::$legacyOnDisk = false;
        }

        $yamlContent = Yaml::dump($content, 5, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
        file_put_contents(self::$configFilePath, $yamlContent);
        self::$loadedYaml = $yamlContent;
        $cacheFile        = self::cachePath();

        if (is_file($cacheFile)) {
            @unlink($cacheFile);
        }
    }

    public static function ignoreInGit(string $entry): void
    {
        self::init();
        ConfigEnvironment::ignoreInGit(self::$configFilePath, $entry);
    }

    /** @api */
    public static function path(): string
    {
        self::init();

        return self::$configFilePath;
    }

    public static function backupPath(): string
    {
        self::init();

        return self::$configFilePath . '.bak';
    }

    /** @return list<string> */
    public static function pendingMigrations(): array
    {
        if (!self::exists()) {
            return [];
        }

        $raw = self::readYaml();

        return $raw === null ? [] : ConfigMigration::describe(ConfigStoreHelper::parseYaml($raw));
    }

    public static function migrateFile(): bool
    {
        if (!self::exists()) {
            return false;
        }

        self::$cachedContent = null;
        $content             = self::loadConfig();

        if (!self::$legacyOnDisk) {
            return false;
        }

        self::saveConfig($content);

        return true;
    }

    public static function baseConfigPath(): string
    {
        return __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Commands' . DIRECTORY_SEPARATOR . 'laradumps-base.yaml';
    }

    /**
     * @api
     *
     * @param  array<string, mixed>  $defaults
     */
    public static function registerDefaults(array $defaults): void
    {
        self::$registeredDefaults[] = $defaults;
    }

    public static function defaults(): array
    {
        $defaults = self::baseDefaults();

        foreach (self::$registeredDefaults as $extra) {
            $defaults = array_replace_recursive($defaults, $extra);
        }

        return $defaults;
    }

    private static function baseDefaults(): array
    {
        try {
            return (array) Yaml::parseFile(self::baseConfigPath());
        } catch (ParseException) {
            return [];
        }
    }

    public static function selfHeal(): bool
    {
        static $done = false;

        if ($done) {
            return false;
        }

        $done = true;

        if (runningInTest() || !self::exists()) {
            return false;
        }

        try {
            return self::complete();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function complete(?array $defaults = null): bool
    {
        $current = self::loadConfig();

        return self::saveIfChanged(ConfigStoreHelper::reconcile($defaults ?? self::defaults(), $current, prune: false), $current);
    }

    /** @api */
    public static function sync(?array $defaults = null): bool
    {
        $current    = self::loadConfig();
        $reconciled = ConfigStoreHelper::reconcile($defaults ?? self::defaults(), $current);

        return self::saveIfChanged(ConfigStoreHelper::keepLensPlugins($reconciled, $current), $current);
    }

    private static function saveIfChanged(array $content, array $current): bool
    {
        if ($content === $current && !self::$legacyOnDisk) {
            return false;
        }

        self::saveConfig($content);

        return true;
    }

    /**
     * @api
     *
     * @return array{missing: list<string>, removed: list<string>, legacy: bool}
     */
    public static function pendingSync(?array $defaults = null): array
    {
        if (!self::exists()) {
            return ['missing' => [], 'removed' => [], 'legacy' => false];
        }

        $defaults ??= self::defaults();
        $current = self::loadConfig();

        return [
            'missing' => ConfigStoreHelper::diffKeys($defaults, $current),
            'removed' => ConfigStoreHelper::diffKeys($current, ConfigStoreHelper::keepLensPlugins($defaults, $current)),
            'legacy'  => self::$legacyOnDisk,
        ];
    }

    public static function publish(string $pwd, string $filepath): bool
    {
        try {
            /** @var array $fileContent */
            $fileContent            = Yaml::parseFile($filepath);
            $fileContent['project'] = [...(array) ($fileContent['project'] ?? []), ...self::detectedProject(), 'path' => $pwd];

            self::saveConfig($fileContent);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /** @return array{wsl?: string, workdir?: string} */
    public static function detectedProject(): array
    {
        return ConfigEnvironment::detectedProject();
    }

    /** @api */
    public static function sendInTests(bool $on): void
    {
        self::$sendInTests = $on;
    }

    public static function offInTests(): bool
    {
        return runningInTest() && !self::$sendInTests && !boolval(self::loadConfig()['app']['in_testing'] ?? false);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $fromEnv = ConfigEnvironment::envOverride($key);

        if ($fromEnv !== null) {
            return $fromEnv;
        }

        $content          = self::loadConfig();
        $enabledInTesting = boolval($content['app']['in_testing'] ?? false);

        if (runningInTest() && !$enabledInTesting && !self::$sendInTests) {
            return false;
        }

        $current = $content;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($current) || !isset($current[$segment])) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    /** @api */
    public static function observer(string $name): bool
    {
        return self::readObserverToggle('app.observers.', $name);
    }

    /** @api */
    public static function lensObserver(string $name): bool
    {
        return self::readObserverToggle('lens.observers.', $name);
    }

    private static function readObserverToggle(string $prefix, string $name): bool
    {
        $value = self::get($prefix . $name, false);

        return (bool) (is_array($value) ? ($value['enabled'] ?? false) : $value);
    }

    /** @api */
    public static function set(string $key, mixed $value): void
    {
        $content = self::loadConfig();
        $updated = ConfigStoreHelper::setNested($content, explode('.', $key), $value);

        self::saveConfig($updated);
    }

    public static function exists(): bool
    {
        self::init();

        return file_exists(self::$configFilePath);
    }
}
