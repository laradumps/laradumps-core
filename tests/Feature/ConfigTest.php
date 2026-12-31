<?php

use LaraDumps\LaraDumpsCore\Actions\{Config, Envelope};
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class);

describe('Config::get()', function () {
    it('returns default when key does not exist', function () {
        withTempConfig(['app' => ['in_testing' => true, 'port' => 9191]], function () {
            expect(Config::get('config.missing', 'default_val'))->toBe('default_val');
        });
    });

    it('returns nested value by dot notation', function () {
        withTempConfig([
            'app' => ['in_testing' => true],
            'ui'  => ['sleep' => 5],
        ], function () {
            expect(Config::get('ui.sleep', 0))->toBe(5);
        });
    });

    it('returns false in test context when enabled_in_testing is false', function () {
        withTempConfig([
            'app' => ['in_testing' => false],
            'ui'  => ['sleep' => 5],
        ], function () {
            // runningInTest() returns true in phpunit context
            expect(Config::get('ui.sleep', 0))->toBeFalse();
        });
    });

    it('reads lens setting from the environment when there is no yaml file', function () {
        $ref   = new ReflectionClass(Config::class);
        $path  = $ref->getProperty('configFilePath');
        $cache = $ref->getProperty('cachedContent');
        $path->setValue(null, sys_get_temp_dir() . '/laradumps-missing-' . uniqid() . '/laradumps.yaml');
        $cache->setValue(null, null);

        putenv('LARADUMPS_LENS=false');

        try {
            expect(Config::get('lens.enabled'))->toBeFalse();
        } finally {
            putenv('LARADUMPS_LENS');
        }
    });

    it('lets an env var override the yaml value', function () {
        withTempConfig([
            'app'  => ['in_testing' => true],
            'lens' => ['enabled' => true],
        ], function () {
            putenv('LARADUMPS_LENS=false');

            try {
                expect(Config::get('lens.enabled'))->toBeFalse();
            } finally {
                putenv('LARADUMPS_LENS');
            }
        });
    });

    it('takes the project path from the environment, so a committed yaml can leave it empty', function (?string $yamlPath) {
        withTempConfig([
            'app'     => ['in_testing' => true],
            'project' => ['path' => $yamlPath],
        ], function () use ($yamlPath) {
            putenv('LARADUMPS_PROJECT_PATH=/Users/ana/shop/');

            try {
                expect(Envelope::project()['path'])->toBe('/Users/ana/shop/');

                putenv('LARADUMPS_PROJECT_PATH=');
                expect(Envelope::project()['path'] ?? null)->toBe($yamlPath);
            } finally {
                putenv('LARADUMPS_PROJECT_PATH');
            }
        });
    })->with([
        'empty in the yaml'  => [null],
        'filled in the yaml' => ['/Users/taylor/shop/'],
    ]);

    it('picks up edits to the file in long-lived processes, at most once a second', function () {
        withTempConfig(['app' => ['in_testing' => true, 'observers' => ['dump' => true]]], function ($file) {
            expect(Config::get('app.observers.dump'))->toBeTrue();

            file_put_contents($file, Yaml::dump(['version' => 4, 'app' => ['in_testing' => true, 'observers' => ['dump' => false]]]));
            expect(Config::get('app.observers.dump'))->toBeTrue();

            $checkedAt = new ReflectionProperty(Config::class, 'checkedAt');
            $checkedAt->setValue(null, microtime(true) - 1);
            expect(Config::get('app.observers.dump'))->toBeFalse();
        });
    });
});

describe('Config::exists()', function () {
    it('returns true when config file exists', function () {
        withTempConfig(['app' => ['in_testing' => true]], function () {
            expect(Config::exists())->toBeTrue();
        });
    });

    it('returns false when config file does not exist', function () {
        $ref   = new ReflectionClass(Config::class);
        $path  = $ref->getProperty('configFilePath');
        $cache = $ref->getProperty('cachedContent');

        $orig      = $path->isInitialized() ? $path->getValue(null) : null;
        $origCache = $cache->getValue(null);

        $path->setValue(null, '/non/existent/path/laradumps.yaml');
        $cache->setValue(null, null);

        $result = Config::exists();

        if ($orig !== null) {
            $path->setValue(null, $orig);
        }
        $cache->setValue(null, $origCache);

        expect($result)->toBeFalse();
    });
});

describe('Config::set()', function () {
    it('sets and persists a nested value', function () {
        withTempConfig([
            'app' => ['in_testing' => true],
            'ui'  => ['sleep' => 0],
        ], function () {
            Config::set('ui.sleep', 3);
            expect(Config::get('ui.sleep'))->toBe(3);
        });
    });

    it('creates intermediate keys when they do not exist', function () {
        withTempConfig([
            'app' => ['in_testing' => true],
        ], function () {
            Config::set('new_section.new_key', 'value');
            expect(Config::get('new_section.new_key'))->toBe('value');
        });
    });
});

describe('Config::publish()', function () {
    it('returns true and writes project_path on success', function () {
        $srcFile = sys_get_temp_dir() . '/ld_publish_src_' . uniqid() . '.yaml';
        file_put_contents($srcFile, Yaml::dump([
            'app' => ['in_testing' => true, 'port' => 9191],
        ]));

        withTempConfig(['app' => ['in_testing' => true]], function () use ($srcFile) {
            $result = Config::publish('/my/project/', $srcFile);
            expect($result)->toBeTrue();
            expect(Config::get('project.path'))->toBe('/my/project/');
        });

        @unlink($srcFile);
    });

    it('returns false when source file does not exist', function () {
        withTempConfig(['app' => ['in_testing' => true]], function () {
            expect(Config::publish('/pwd/', '/non/existent/file.yaml'))->toBeFalse();
        });
    });
});

describe('Config::loadConfig() with invalid YAML', function () {
    it('returns empty array when YAML file is malformed (ParseException)', function () {
        $ref   = new ReflectionClass(Config::class);
        $path  = $ref->getProperty('configFilePath');
        $cache = $ref->getProperty('cachedContent');

        $orig      = $path->isInitialized() ? $path->getValue(null) : null;
        $origCache = $cache->getValue(null);

        // Create a file with invalid YAML
        $dir = sys_get_temp_dir() . '/laradumps_invalid_yaml_' . uniqid();
        mkdir($dir);
        $file = $dir . '/laradumps.yaml';
        file_put_contents($file, "invalid: yaml: [\nbroken");

        $path->setValue(null, $file);
        $cache->setValue(null, null);

        // This should trigger ParseException, config becomes [].
        // Since enabled_in_testing defaults to false and runningInTest() is true,
        // the get() returns false for missing keys in testing context.
        $result = Config::get('any.key', 'fallback');

        if ($orig !== null) {
            $path->setValue(null, $orig);
        }
        $cache->setValue(null, $origCache);

        @unlink($file);
        @rmdir($dir);

        // ParseException was caught, config is empty, runningInTest()=true, enabled_in_testing=false => returns false
        expect($result)->toBeFalse();
    });
});

describe('Config::get() with enabled_in_testing false and missing key', function () {
    it('returns false when key is missing and enabled_in_testing is false', function () {
        withTempConfig([
            'app' => ['in_testing' => false],
        ], function () {
            // Key doesn't exist, runningInTest() is true, enabled_in_testing is false
            expect(Config::get('nonexistent.key', 'default'))->toBeFalse();
        });
    });
});

describe('Config::sync()', function () {
    it('adds keys introduced in the default schema', function () {
        withTempConfig([
            'app' => ['in_testing' => true],
            'ui'  => ['sleep' => 0],
        ], function ($file) {
            $defaults = [
                'app'          => ['in_testing' => false],
                'ui'           => ['sleep' => 0, 'color_in_screen' => false],
                'code_snippet' => ['above' => 7, 'below' => 3],
            ];

            $changed = Config::sync($defaults);

            expect($changed)->toBeTrue();

            $written = Yaml::parseFile($file);
            expect($written['ui'])->toHaveKey('color_in_screen')
                ->and($written['ui']['color_in_screen'])->toBeFalse()
                ->and($written)->toHaveKey('code_snippet')
                ->and($written['code_snippet']['above'])->toBe(7);
        });
    });

    it('removes keys that are no longer in the schema (prune)', function () {
        withTempConfig([
            'app'              => ['in_testing' => true],
            'ui'               => ['sleep' => 0, 'legacy_option' => true],
            'obsolete_section' => ['foo' => 'bar'],
        ], function ($file) {
            $defaults = [
                'app' => ['in_testing' => false],
                'ui'  => ['sleep' => 0],
            ];

            $changed = Config::sync($defaults);

            expect($changed)->toBeTrue();

            $written = Yaml::parseFile($file);
            expect($written['ui'])->not->toHaveKey('legacy_option')
                ->and($written)->not->toHaveKey('obsolete_section');
        });
    });

    it('preserves values the user already set', function () {
        withTempConfig([
            'app' => ['in_testing' => true, 'project_path' => '/my/project/', 'observers' => ['dump' => true]],
            'ui'  => ['sleep' => 5],
        ], function ($file) {
            $defaults = [
                'app' => ['in_testing' => false, 'project_path' => null, 'port' => 9191, 'observers' => ['dump' => false]],
                'ui'  => ['sleep' => 0],
            ];

            Config::sync($defaults);

            $written = Yaml::parseFile($file);
            expect($written['ui']['sleep'])->toBe(5);          // kept
            expect($written['app']['observers']['dump'])->toBeTrue();  // kept
            expect($written['app']['project_path'])->toBe('/my/project/'); // kept
            expect($written['app']['port'])->toBe(9191);           // added
        });
    });

    it('merges nested maps recursively', function () {
        withTempConfig([
            'app'     => ['in_testing' => true],
            'profile' => ['capture' => ['app' => false]],
        ], function ($file) {
            $defaults = [
                'app'     => ['in_testing' => false],
                'profile' => [
                    'auto_middleware' => false,
                    'capture'         => ['app' => true, 'events' => true, 'queries' => true],
                ],
            ];

            Config::sync($defaults);

            $written = Yaml::parseFile($file);
            expect($written['profile']['capture']['app'])->toBeFalse()
                ->and($written['profile']['capture'])->toHaveKey('events')
                ->and($written['profile']['capture']['queries'])->toBeTrue()
                ->and($written['profile']['auto_middleware'])->toBeFalse();
        });
    });

    it('keeps the entries of a list whose default is empty', function () {
        withTempConfig([
            'app'  => ['in_testing' => true],
            'lens' => ['enabled' => true, 'hosts' => ['shop.local', 'staging.example.com']],
        ], function ($file) {
            Config::sync([
                'app'  => ['in_testing' => false],
                'lens' => ['enabled' => true, 'hosts' => []],
            ]);

            expect(Yaml::parseFile($file)['lens']['hosts'])->toBe(['shop.local', 'staging.example.com']);
        });
    });

    it('keeps the switches of Lens plugins, which no default lists', function () {
        $defaults = ['version' => 4, 'app' => ['in_testing' => true], 'lens' => ['observers' => ['queries' => true]]];
        $current  = ['app' => ['in_testing' => true], 'lens' => ['observers' => ['permissions' => true, 'acme' => false], 'old' => 1]];

        withTempConfig($current, function ($file) use ($defaults) {
            expect(Config::pendingSync($defaults))->toBe(['missing' => ['lens.observers.queries'], 'removed' => ['lens.old'], 'legacy' => false])
                ->and(Config::sync($defaults))->toBeTrue()
                ->and(Yaml::parseFile($file)['lens'])->toBe(['observers' => ['queries' => true, 'permissions' => true, 'acme' => false]]);
        });
    });

    it('returns false and does not rewrite when nothing changed', function () {
        $content = [
            'version' => 4,
            'app'     => ['in_testing' => true],
            'ui'      => ['sleep' => 0],
        ];

        withTempConfig($content, function () use ($content) {
            expect(Config::sync($content))->toBeFalse();
        });
    });

    it('falls back to the core defaults when no schema is passed', function () {
        withTempConfig([
            'app' => ['in_testing' => true],
        ], function ($file) {
            $changed = Config::sync();

            expect($changed)->toBeTrue();

            $written = Yaml::parseFile($file);
            expect($written)->toHaveKeys(['version', 'app', 'project', 'ui', 'xdebug'])
                ->and($written['app'])->toHaveKey('in_testing')
                ->and($written['ui'])->toHaveKey('color_in_screen');
        });
    });
});

describe('Config::complete()', function () {
    it('adds the missing keys and removes nothing', function () {
        $defaults = ['app' => ['in_testing' => false, 'port' => 9191], 'ui' => ['sleep' => 0], 'lens' => ['hosts' => []]];
        $current  = ['version' => 4, 'lens' => ['store_mb' => 50, 'hosts' => ['shop.local']], 'app' => ['in_testing' => true], 'extra' => null];

        withTempConfig($current, function ($file) use ($defaults) {
            expect(Config::complete($defaults))->toBeTrue()
                ->and(Yaml::parseFile($file))->toBe([
                    'version' => 4,
                    'lens'    => ['store_mb' => 50, 'hosts' => ['shop.local']],
                    'app'     => ['in_testing' => true, 'port' => 9191],
                    'extra'   => null,
                    'ui'      => ['sleep' => 0],
                ]);
        });
    });

    it('does not rewrite a file that only has extra keys', function () {
        withTempConfig(['version' => 4, 'app' => ['in_testing' => true], 'lens' => ['enabled' => false]], function ($file) {
            $before = file_get_contents($file);

            expect(Config::complete(['version' => 4, 'app' => ['in_testing' => false]]))->toBeFalse()
                ->and(file_get_contents($file))->toBe($before);
        });
    });
});

describe('Config::defaults()', function () {
    it('loads the core base schema from the shipped yaml', function () {
        $defaults = Config::defaults();

        expect($defaults)->toHaveKeys(['version', 'app', 'project', 'ui', 'xdebug'])
            ->and($defaults)->not->toHaveKey('observers')
            ->and($defaults['ui'])->toHaveKey('color_in_screen')
            ->and($defaults['ui']['color_in_screen'])->toBeFalse();
    });

    it('points baseConfigPath at an existing yaml file', function () {
        expect(file_exists(Config::baseConfigPath()))->toBeTrue();
    });

    it('merges registered defaults on top of the core schema', function () {
        $ref      = new ReflectionClass(Config::class);
        $prop     = $ref->getProperty('registeredDefaults');
        $original = $prop->getValue();

        try {
            Config::registerDefaults(['app' => ['observers' => ['dump' => false]], 'logs' => ['info' => true]]);

            $defaults = Config::defaults();

            expect($defaults)->toHaveKey('logs')
                ->and($defaults['app']['observers'])->toHaveKey('dump')
                ->and($defaults['app'])->toHaveKey('port')
                ->and($defaults['ui'])->toHaveKey('color_in_screen');
        } finally {
            $prop->setValue(null, $original);
        }
    });
});

describe('Config::selfHeal()', function () {
    it('is a no-op while running under a test runner', function () {
        expect(Config::selfHeal())->toBeFalse();
    });

    it('keeps what the first ds() of a plain PHP script does not know', function () {
        $dir  = sys_get_temp_dir() . '/ld_heal_' . uniqid();
        $yaml = [
            'app'  => ['host' => '127.0.0.1', 'port' => 1, 'fallback_host' => '', 'observers' => ['queries' => true]],
            'lens' => ['enabled' => false, 'store_mb' => 50, 'observers' => ['gate' => true]],
        ];
        mkdir($dir);
        file_put_contents($dir . '/composer.json', '{}');
        file_put_contents($dir . '/laradumps.yaml', Yaml::dump(['version' => 4, ...$yaml], 5));
        file_put_contents($dir . '/script.php', '<?php require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . "; ds('x');");

        $cwd = (string) getcwd();
        chdir($dir);

        try {
            exec(escapeshellarg(PHP_BINARY) . ' script.php 2>&1', $output, $exit);

            $written = Yaml::parseFile($dir . '/laradumps.yaml');

            expect($exit)->toBe(0, implode(PHP_EOL, $output))
                ->and($written['lens'])->toBe($yaml['lens'])
                ->and($written['app']['observers'])->toBe(['queries' => true])
                ->and($written['app']['port'])->toBe(1)
                ->and($written['ui']['max_items'])->toBe(2500);
        } finally {
            chdir($cwd);
            array_map(unlink(...), (array) glob($dir . '/*'));
            @rmdir($dir);
        }
    });
});

describe('Config config discovery (traverse-up bound)', function () {
    function locate(string $startDir): string
    {
        $ref = new ReflectionClass(Config::class);
        $m   = $ref->getMethod('locateConfigFile');

        return $m->invoke(null, $startDir);
    }

    it('does not escape above the nearest composer.json', function () {
        $root = sys_get_temp_dir() . '/ld_bound_' . uniqid();
        mkdir($root . '/project/sub', 0777, true);
        // Stray config ABOVE the project root — must NOT be picked up
        file_put_contents($root . '/laradumps.yaml', "config:\n  sleep: 9\n");
        file_put_contents($root . '/project/composer.json', '{}');

        $located = locate($root . '/project/sub');

        expect($located)->not->toBe(realpath($root) . DIRECTORY_SEPARATOR . 'laradumps.yaml');

        // cleanup
        @unlink($root . '/laradumps.yaml');
        @unlink($root . '/project/composer.json');
        @rmdir($root . '/project/sub');
        @rmdir($root . '/project');
        @rmdir($root);
    });

    it('finds laradumps.yaml at the project root from a subdirectory', function () {
        $root = sys_get_temp_dir() . '/ld_bound_' . uniqid();
        mkdir($root . '/sub', 0777, true);
        file_put_contents($root . '/composer.json', '{}');
        file_put_contents($root . '/laradumps.yaml', "config:\n  sleep: 1\n");

        $located = locate($root . '/sub');

        expect($located)->toBe(realpath($root) . DIRECTORY_SEPARATOR . 'laradumps.yaml');

        @unlink($root . '/laradumps.yaml');
        @unlink($root . '/composer.json');
        @rmdir($root . '/sub');
        @rmdir($root);
    });
});
