<?php

use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Commands\InitCommand;
use Symfony\Component\Console\Tester\CommandTester;

it('adds laradumps.yaml to .gitignore once, even when the backup is already listed', function () {
    $dir = sys_get_temp_dir() . '/ld_init_' . uniqid();
    mkdir($dir);
    file_put_contents($dir . '/.gitignore', "vendor\nlaradumps.yaml.bak");

    $ref   = new ReflectionClass(Config::class);
    $path  = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old   = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $dir . '/laradumps.yaml');
    $cache->setValue(null, null);

    try {
        $tester = new CommandTester(new InitCommand());

        expect($tester->execute(['pwd' => $dir]))->toBe(0)
            ->and(file_exists($dir . '/laradumps.yaml'))->toBeTrue();

        $tester->execute(['pwd' => $dir]);

        expect(file_get_contents($dir . '/.gitignore'))->toBe("vendor\nlaradumps.yaml.bak\nlaradumps.yaml\n");
    } finally {
        if ($old[0] !== null) {
            $path->setValue(null, $old[0]);
        }
        $cache->setValue(null, $old[1]);
        @unlink($dir . '/laradumps.yaml');
        @unlink($dir . '/.gitignore');
        @rmdir($dir);
    }
});
