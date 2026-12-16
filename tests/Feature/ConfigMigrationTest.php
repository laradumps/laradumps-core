<?php

use LaraDumps\LaraDumpsCore\Actions\{Config, ConfigMigration};
use LaraDumps\LaraDumpsCore\Commands\MigrateCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class);

$legacy = [
    'app' => [
        'dispatcher'     => 'curl',
        'primary_host'   => '127.0.0.1',
        'secondary_host' => 'host.docker.internal',
        'port'           => 9191,
        'workdir'        => '/var/www/html/',
        'project_path'   => '/Users/ana/shop/',
        'wsl_config'     => 'wsl+Ubuntu/',
    ],
    'config'       => ['sleep' => 0, 'macos_auto_launch' => true, 'grouped_dumps' => false, 'color_in_screen' => true],
    'observers'    => ['auto_invoke_app' => true, 'enabled_in_testing' => false, 'dump' => true, 'queries' => true, 'logs' => false, 'mail' => true],
    'logs'         => ['info' => true, 'vendor' => false],
    'queries'      => ['explain' => true],
    'slow_queries' => ['threshold_in_ms' => 300],
    'profiler'     => ['auto_middleware' => false, 'capture' => ['app' => true]],
    'code_snippet' => ['above' => 7, 'below' => 3],
    'lens'         => ['enabled' => false],
    'xdebug'       => ['client_port' => 9003],
];

it('moves every v1 key to its v4 place', function () use ($legacy) {
    expect(ConfigMigration::migrate($legacy))->toEqual([
        'version' => 4,
        'app'     => [
            'dispatcher'    => 'curl',
            'port'          => 9191,
            'host'          => '127.0.0.1',
            'fallback_host' => 'host.docker.internal',
            'in_testing'    => false,
            'observers'     => [
                'dump'     => true,
                'mail'     => true,
                'logs'     => ['enabled' => false, 'info' => true, 'vendor' => false],
                'profiler' => ['enabled' => false, 'auto_middleware' => false, 'capture' => ['app' => true]],
                'brain'    => true,
            ],
        ],
        'lens'    => ['enabled' => false, 'slow_query_ms' => 300, 'observers' => ['livewire' => true]],
        'xdebug'  => ['client_port' => 9003],
        'project' => ['path' => '/Users/ana/shop/', 'workdir' => '/var/www/html/', 'wsl' => 'wsl+Ubuntu/'],
        'ui'      => [
            'sleep'           => 0,
            'auto_launch'     => true,
            'grouped_dumps'   => false,
            'color_in_screen' => true,
            'raise_app'       => true,
            'code_snippet'    => ['above' => 7, 'below' => 3],
        ],
    ]);
});

it('drops the observers that only feed Lens from a v2 file and keeps jobs and mail as app observers', function () {
    $config = ['version' => 2, 'observers' => ['queries' => ['enabled' => true, 'explain' => true], 'jobs' => true, 'mail' => false, 'http' => true, 'brain' => true, 'slow_queries' => true, 'logs' => true]];

    expect(ConfigMigration::needsMigration($config))->toBeTrue()
        ->and(ConfigMigration::migrate($config))->toBe([
            'version' => 4,
            'app'     => ['observers' => ['jobs' => true, 'mail' => false, 'logs' => true, 'brain' => true]],
            'lens'    => ['observers' => ['livewire' => true]],
        ])
        ->and(ConfigMigration::describe($config))->toBe([
            'Upgraded format from v2 to v4',
            'Removed observers.queries, observers.slow_queries, observers.http, observers.brain (Lens records them)',
            'Moved observers.* to app.observers.*',
            'Removed settings observers.queries.explain (Lens has no equivalent)',
            'Enabled official Lens plugins (app.observers.brain, lens.observers.livewire)',
        ]);
});

it('moves the v2 observers and in_testing under app, keeping what app.observers already has', function () {
    $v2 = [
        'version'   => 2,
        'app'       => ['host' => '127.0.0.1', 'observers' => ['dump' => false]],
        'observers' => ['in_testing' => true, 'dump' => true, 'logs' => ['enabled' => true, 'info' => false]],
        'lens'      => ['enabled' => true],
    ];

    $migrated = ConfigMigration::migrate($v2);

    expect($migrated)->toBe([
        'version' => 4,
        'app'     => [
            'host'       => '127.0.0.1',
            'observers'  => ['dump' => false, 'logs' => ['enabled' => true, 'info' => false], 'brain' => true],
            'in_testing' => true,
        ],
        'lens' => ['enabled' => true, 'observers' => ['livewire' => true]],
    ])
        ->and(ConfigMigration::describe($v2))->toContain('Moved observers.* to app.observers.* and observers.in_testing to app.in_testing')
        ->and(ConfigMigration::needsMigration($migrated))->toBeFalse()
        ->and(ConfigMigration::migrate($migrated))->toBe($migrated);
});

it('lists the dropped v4 settings and copies the slow query threshold to lens.slow_query_ms', function () use ($legacy) {
    $migrated = ConfigMigration::migrate($legacy);

    expect($migrated['lens'])->toBe(['enabled' => false, 'slow_query_ms' => 300, 'observers' => ['livewire' => true]])
        ->and(ConfigMigration::describe($legacy))->toContain(
            'Removed settings queries.explain, slow_queries.threshold_in_ms (Lens has no equivalent)',
            'Copied slow_queries.threshold_in_ms to lens.slow_query_ms'
        );
});

it('dumps empty lists as [] in the saved yaml', function () {
    $dir = sys_get_temp_dir() . '/ld_core_yaml_' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir . '/laradumps.yaml', "version: 4\nlens:\n  hosts: []\n");
    $ref   = new ReflectionClass(Config::class);
    $path  = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old   = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $dir . '/laradumps.yaml');
    $cache->setValue(null, null);

    try {
        Config::set('lens.enabled', true);

        expect(file_get_contents($dir . '/laradumps.yaml'))->toContain('hosts: []')->not->toContain('{  }');
    } finally {
        if ($old[0] !== null) {
            $path->setValue(null, $old[0]);
        }
        $cache->setValue(null, $old[1]);
        @unlink($dir . '/laradumps.yaml');
        @rmdir($dir);
    }
});

it('writes the main sections first', function () use ($legacy) {
    expect(array_keys(ConfigMigration::migrate($legacy)))->toBe(['version', 'app', 'project', 'ui', 'lens', 'xdebug']);
});

it('leaves a v3 file and an empty file alone', function () use ($legacy) {
    $v3 = ConfigMigration::migrate($legacy);

    expect(ConfigMigration::migrate($v3))->toBe($v3)
        ->and(ConfigMigration::migrate([]))->toBe([]);
});

it('reads a v1 file through the v3 keys, and `migrate` rewrites it keeping a backup', function () use ($legacy) {
    $dir  = sys_get_temp_dir() . '/ld_migrate_' . uniqid();
    $file = $dir . '/laradumps.yaml';
    mkdir($dir);
    file_put_contents($dir . '/.gitignore', "vendor\nlaradumps.yaml");
    file_put_contents($file, Yaml::dump(['observers' => ['enabled_in_testing' => true] + $legacy['observers']] + $legacy, 4));

    $ref   = new ReflectionClass(Config::class);
    $path  = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old   = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $file);
    $cache->setValue(null, null);

    try {
        expect(Config::get('project.path'))->toBe('/Users/ana/shop/')
            ->and(Config::observer('dump'))->toBeTrue()
            ->and(Config::observer('logs'))->toBeFalse()
            ->and(Config::get('app.observers.queries'))->toBeNull();

        $tester = new CommandTester(new MigrateCommand());
        $tester->execute([]);
        expect($tester->getDisplay())->toContain('laradumps.yaml migrated.')
            ->and($tester->getDisplay())->toContain('Upgraded format from v1 to v4')
            ->and($tester->getDisplay())->toContain('queries.explain')
            ->and(Yaml::parseFile($file)['version'])->toBe(4)
            ->and(Yaml::parseFile($file . '.bak'))->not->toHaveKey('version')
            ->and(file_get_contents($dir . '/.gitignore'))->toBe("vendor\nlaradumps.yaml\nlaradumps.yaml.bak\n");

        $tester->execute([]);
        expect($tester->getDisplay())->toContain('already up to date');
    } finally {
        if ($old[0] !== null) {
            $path->setValue(null, $old[0]);
        }
        $cache->setValue(null, $old[1]);
        @unlink($file);
        @unlink($file . '.bak');
        @unlink($dir . '/.gitignore');
        @rmdir($dir);
    }
});

it('moves gate, cache, commands and scheduled_commands from observers to lens.observers even in a v2 file', function () {
    $v2 = [
        'version'   => 2,
        'app'       => ['host' => '127.0.0.1'],
        'observers' => [
            'dump'               => true,
            'gate'               => true,
            'cache'              => false,
            'commands'           => true,
            'scheduled_commands' => false,
        ],
        'lens' => ['enabled' => true, 'hosts' => []],
    ];

    expect(ConfigMigration::needsMigration($v2))->toBeTrue();

    $migrated = ConfigMigration::migrate($v2);

    expect($migrated['app']['observers'])->toBe(['dump' => true, 'brain' => true])
        ->and($migrated['lens']['observers'])->toBe([
            'gate'               => true,
            'cache'              => false,
            'commands'           => true,
            'scheduled_commands' => false,
            'livewire'           => true,
        ])
        ->and(ConfigMigration::needsMigration($migrated))->toBeFalse();
});

it('migrates retired app observers via the migrate command and reads them through Config::lensObserver', function () {
    $dir  = sys_get_temp_dir() . '/ld_migrate_lens_' . uniqid();
    $file = $dir . '/laradumps.yaml';
    mkdir($dir);
    file_put_contents($file, Yaml::dump([
        'version'   => 2,
        'observers' => [
            'in_testing'         => true,
            'dump'               => false,
            'gate'               => true,
            'cache'              => false,
            'commands'           => false,
            'scheduled_commands' => false,
        ],
        'lens' => ['enabled' => true],
    ], 4));

    $ref   = new ReflectionClass(Config::class);
    $path  = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old   = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $file);
    $cache->setValue(null, null);

    try {
        $tester = new CommandTester(new MigrateCommand());
        $tester->execute([]);

        expect($tester->getDisplay())->toContain('laradumps.yaml migrated.')
            ->and($tester->getDisplay())->toContain('observers.gate')
            ->and($tester->getDisplay())->toContain('lens.observers.*')
            ->and(Config::lensObserver('gate'))->toBeTrue()
            ->and(Config::lensObserver('cache'))->toBeFalse()
            ->and(Config::lensObserver('commands'))->toBeFalse()
            ->and(Config::lensObserver('scheduled_commands'))->toBeFalse()
            ->and(Yaml::parseFile($file))->not->toHaveKey('observers')
            ->and(Yaml::parseFile($file)['app'])->toBe(['in_testing' => true, 'observers' => ['dump' => false, 'brain' => true]])
            ->and(Yaml::parseFile($file)['lens']['observers'])->toBe([
                'gate'               => true,
                'cache'              => false,
                'commands'           => false,
                'scheduled_commands' => false,
                'livewire'           => true,
            ]);

        $tester->execute([]);
        expect($tester->getDisplay())->toContain('already up to date');
    } finally {
        if ($old[0] !== null) {
            $path->setValue(null, $old[0]);
        }
        $cache->setValue(null, $old[1]);
        @unlink($file);
        @unlink($file . '.bak');
        @rmdir($dir);
    }
});

it('reports missing and removed keys via pendingSync without modifying disk', function () {
    $dir  = sys_get_temp_dir() . '/ld_pending_' . uniqid();
    $file = $dir . '/laradumps.yaml';
    mkdir($dir);
    file_put_contents($file, Yaml::dump([
        'version' => 4,
        'stale'   => true,
    ], 4));

    $ref   = new ReflectionClass(Config::class);
    $path  = $ref->getProperty('configFilePath');
    $cache = $ref->getProperty('cachedContent');
    $old   = [$path->isInitialized() ? $path->getValue() : null, $cache->getValue()];
    $path->setValue(null, $file);
    $cache->setValue(null, null);

    try {
        $diff = Config::pendingSync(['version' => 4, 'ui' => ['max_items' => 2500]]);

        expect($diff['missing'])->toBe(['ui'])
            ->and($diff['removed'])->toBe(['stale'])
            ->and($diff['legacy'])->toBeFalse()
            ->and(Yaml::parseFile($file))->toBe(['version' => 4, 'stale' => true]);
    } finally {
        if ($old[0] !== null) {
            $path->setValue(null, $old[0]);
        }
        $cache->setValue(null, $old[1]);
        @unlink($file);
        @rmdir($dir);
    }
});

it('upgrades v3 to v4 flipping explicit brain and livewire false to true while preserving v4 choices', function () {
    $v3 = [
        'version' => 3,
        'app'     => ['observers' => ['dump' => false, 'brain' => false]],
        'lens'    => ['observers' => ['cache' => false, 'livewire' => false]],
    ];

    expect(ConfigMigration::needsMigration($v3))->toBeTrue();

    $v4 = ConfigMigration::migrate($v3);

    expect($v4['version'])->toBe(4)
        ->and($v4['app']['observers']['brain'])->toBeTrue()
        ->and($v4['lens']['observers']['livewire'])->toBeTrue()
        ->and($v4['lens']['observers']['cache'])->toBeFalse()
        ->and(ConfigMigration::needsMigration($v4))->toBeFalse();

    $optedOut = [
        'version' => 4,
        'app'     => ['observers' => ['brain' => false]],
        'lens'    => ['observers' => ['livewire' => false]],
    ];

    expect(ConfigMigration::needsMigration($optedOut))->toBeFalse()
        ->and(ConfigMigration::migrate($optedOut))->toBe($optedOut);
});

it('matches every shared yaml migration contract fixture with the desktop app', function () {
    $fixturesDir = dirname(__DIR__, 3) . '/app/src/shared/contract/fixtures/yaml-migration';

    if (!is_dir($fixturesDir)) {
        $this->markTestSkipped('Shared app yaml-migration fixtures directory not found next to laradumps-core.');
    }

    $inputs = glob($fixturesDir . '/*.input.yaml') ?: [];
    sort($inputs);

    expect($inputs)->not->toBeEmpty();

    foreach ($inputs as $inputPath) {
        $expectedPath = str_replace('.input.yaml', '.expected.yaml', $inputPath);
        $input        = Yaml::parseFile($inputPath);
        $expected     = Yaml::parseFile($expectedPath);

        expect(ConfigMigration::migrate($input))->toBe($expected, basename($inputPath))
            ->and(ConfigMigration::needsMigration($expected))->toBeFalse(basename($expectedPath))
            ->and(ConfigMigration::migrate($expected))->toBe($expected, basename($expectedPath));
    }
});
