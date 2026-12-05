<?php

use LaraDumps\LaraDumpsCore\Actions\Config;
use Symfony\Component\Yaml\Yaml;

uses()->beforeEach(fn () => (new ReflectionProperty(Config::class, 'checkedAt'))->setValue(null, PHP_FLOAT_MAX))->in(__DIR__);

function adjustPathToDirectorySeparator(string $path): string
{
    return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
}

function withTempConfig(array $content, callable $fn): void
{
    $dir = sys_get_temp_dir() . '/laradumps_config_test_' . uniqid();
    mkdir($dir);
    $file = $dir . '/laradumps.yaml';

    file_put_contents($file, Yaml::dump(['version' => 3] + $content));

    $ref  = new ReflectionClass(Config::class);
    $path = $ref->getProperty('configFilePath');
    $path->setAccessible(true);
    $cache = $ref->getProperty('cachedContent');
    $cache->setAccessible(true);

    $originalPath  = $path->isInitialized() ? $path->getValue(null) : null;
    $originalCache = $cache->getValue(null);

    $path->setValue(null, $file);
    $cache->setValue(null, null);

    try {
        $fn($file, $dir);
    } finally {
        if ($originalPath !== null) {
            $path->setValue(null, $originalPath);
        }
        $cache->setValue(null, $originalCache);
        @unlink($file);
        @rmdir($dir);
    }
}
