<?php

use LaraDumps\LaraDumpsCore\Commands\{CheckCommand, CheckFileScanner};
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

function startCommandApplication(array $arguments): CommandTester
{
    $application = new Application();

    // Support for Symfony <8 (add method) and Symfony >=8 (addCommand method)
    if (method_exists($application, 'add')) {
        $application->add(new CheckCommand());
    } else {
        $application->addCommand(new CheckCommand());
    }

    $command = $application->find('check');

    $commandTester = new CommandTester($command);

    $commandTester->execute([
        'command' => $command->getName(),
        ...$arguments,
    ]);

    return $commandTester;
}

function stripAnsiColors(string $text): string
{
    return preg_replace('/\e\[[0-9;]*[mK]/', '', $text);
}

it('shows message if "dir" parameter is empty', function () {
    $commandTester = startCommandApplication([]);

    $output = stripAnsiColors($commandTester->getDisplay());

    expect($output)
        ->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated');
});

it('checks command works properly', function () {
    $commandTester = startCommandApplication([
        '--dir'          => sprintf('tests%sFixtures', DIRECTORY_SEPARATOR),
        '--ignore-files' => vsprintf('tests%sFixtures%sds_env', [DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR]),
    ]);

    $output = stripAnsiColors($commandTester->getDisplay());

    expect($output)
        ->toContain('LaraDumps is searching for words used in debugging in: ' . sprintf('tests%sFixtures', DIRECTORY_SEPARATOR))
        ->and($output)
        ->not->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated')
        ->toContain('1/2')
        ->toContain(
            'ds(\'this is a function to check!\')',
            '@ds("this is a directive to check!")',
        )
        ->not->toContain(
            'dump(\'this is a function to check!\')',
            'dd(\'this is a function to check!\')',
            '//ds(\'this is a function to check!\')'
        )
        ->toContain('ERROR - Found 5 errors / 2 files');
});

it('checks command with "dump", "dd" works properly', function () {
    $commandTester = startCommandApplication([
        '--dir'          => sprintf('tests%sFixtures', DIRECTORY_SEPARATOR),
        '--ignore-files' => vsprintf('tests%sFixtures%sds_env', [DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR]),
        '--text'         => 'dump,dd',
    ]);

    $output = stripAnsiColors($commandTester->getDisplay());

    expect($output)
        ->toContain('LaraDumps is searching for words used in debugging in: ' . sprintf('tests%sFixtures', DIRECTORY_SEPARATOR))
        ->and($output)
        ->not->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated')
        ->toContain('1/2')
        ->toContain(
            'dump(\'this is a function to check!\')',
            'dd(\'this is a function to check!\')',
            '//dd(\'this is a function to check!\')',
            'dd(\'this is a blade function to check!\')',
            '@dd(\'this is a blade directive to check!\')',
        )
        ->toContain('ERROR - Found 12 errors / 2 files');
});

it('checks command without "dump", "dd" works property', function () {
    $commandTester = startCommandApplication([
        '--dir'          => sprintf('tests%sFixtures', DIRECTORY_SEPARATOR),
        '--ignore-files' => vsprintf('tests%sFixtures%sds_env', [DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR]),
    ]);

    $output = stripAnsiColors($commandTester->getDisplay());

    expect($output)
        ->toContain('LaraDumps is searching for words used in debugging in: ' . sprintf('tests%sFixtures', DIRECTORY_SEPARATOR))
        ->and($output)
        ->not->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated')
        ->toContain('1/2')
        ->toContain(
            'ds(\'this is a function to check!\');',
            ' @ds("this is a directive to check!")',
            '->ds("this is a collect function to check!")',
            'ds(\'this is a blade function to check!\')',
            '@ds(\'this is a blade directive to check!\')',
        )
        ->toContain('ERROR - Found 5 errors / 2 files');
});

it('checks command with "dd" and "--exactly" works property', function () {
    $commandTester = startCommandApplication([
        '--dir'          => sprintf('tests%sFixtures', DIRECTORY_SEPARATOR),
        '--ignore-files' => vsprintf('tests%sFixtures%sds_env', [DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR]),
        '--exactly'      => true,
        '--text'         => 'dd',
    ]);

    $output = stripAnsiColors($commandTester->getDisplay());

    expect($output)
        ->toContain('LaraDumps is searching for words used in debugging in: ' . sprintf('tests%sFixtures', DIRECTORY_SEPARATOR))
        ->not->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated')
        ->toContain('1/2')
        ->not->toContain(
            'ds(\'this is a function to check!\');',
            '@ds("this is a function to check!")',
            'ds(\'this is a blade function to check!\')',
            '@ds(\'this is a blade directive to check!\')',
        )
        ->toContain(
            'dd(\'this is a function to check!\');',
            '@dd("this is a directive to check!")',
            'dd(\'this is a blade function to check!\')',
            '@dd(\'this is a blade directive to check!\')',
        )
        ->toContain('ERROR - Found 6 errors / 2 files');
});

it('check command with custom extensions works properly', function () {
    $commandTester = startCommandApplication([
        '--dir'          => sprintf('tests%sFixtures', DIRECTORY_SEPARATOR),
        '--ignore-files' => vsprintf('tests%sFixtures%sds_env, tests%sFixtures%sAnotherFunctionsToCheck.php', [DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR]),
        '--extension'    => 'php,twig',
    ]);

    $output = $commandTester->getDisplay();

    expect($output)
        ->toContain('LaraDumps is searching for words used in debugging in: ' . sprintf('tests%sFixtures', DIRECTORY_SEPARATOR))
        ->and($output)
        ->not->toContain('Whoops. Specify the folders you need to search in --dir option in the comma separated')
        ->toContain('1/3')
        ->toContain(
            '{{ ds(\'this is a twig function to check!\')',
            '{{ds(\'this is a twig function to check!\')',
        )
        ->toContain('ERROR - Found 7 errors / 3 files');
});

it('scans only visible files with the given extensions and skips ignored directories', function () {
    $root = sys_get_temp_dir() . '/laradumps-check-' . uniqid();

    foreach (['app/Http', 'app/.git', 'app/node_modules', 'app/CVS', 'outside'] as $folder) {
        mkdir("{$root}/{$folder}", recursive: true);
    }

    foreach (['app/Found.php', 'app/Http/Deep.php', 'app/view.twig', 'app/.hidden.php', 'app/.git/Hook.php', 'app/node_modules/Package.php', 'app/CVS/Old.php', 'outside/Linked.php'] as $path) {
        file_put_contents("{$root}/{$path}", "<?php\nds('{$path}');\n");
    }

    symlink("{$root}/outside", "{$root}/app/linked");

    try {
        $files = array_map(
            fn (SplFileInfo $file): string => $file->getFilename(),
            CheckFileScanner::findFiles(["{$root}/app"], ['php']),
        );

        expect($files)->toEqualCanonicalizing(['Found.php', 'Deep.php'])
            ->and(CheckFileScanner::findFiles(["{$root}/{app,outside}"], ['php', 'twig']))->toHaveCount(4)
            ->and(fn () => CheckFileScanner::findFiles(["{$root}/missing"], ['php']))
            ->toThrow(InvalidArgumentException::class, 'directory does not exist');
    } finally {
        exec('rm -rf ' . escapeshellarg($root));
    }
});

it('asks for a folder when "dir" has only separators', function () {
    $commandTester = startCommandApplication(['--dir' => ' , ']);

    expect(stripAnsiColors($commandTester->getDisplay()))->toContain('Whoops. Specify the folders')
        ->and($commandTester->getStatusCode())->toBe(1);
});

/**
 * @param  array<string, string>  $files
 * @return array{int, string}
 */
function checkInProject(array $files, string $options, ?Closure $prepare = null): array
{
    $cwd  = (string) getcwd();
    $root = sys_get_temp_dir() . '/laradumps-check-' . uniqid();

    foreach ($files as $path => $contents) {
        $folder = dirname("{$root}/{$path}");
        is_dir($folder) || mkdir($folder, recursive: true);
        file_put_contents("{$root}/{$path}", $contents);
    }

    chdir($root);

    try {
        if ($prepare instanceof Closure) {
            $prepare();
        }

        $input  = new StringInput($options);
        $output = new BufferedOutput();
        $code   = (new CheckCommand())->run($input, $output);

        return [$code, stripAnsiColors($output->fetch())];
    } finally {
        chdir($cwd);
        exec('rm -rf ' . escapeshellarg($root));
    }
}

it('skips the directories in "--ignore", never lines that contain their name', function (string $ignore, array $found) {
    $call = "<?php\nds('Legacy app/Legacy');\n";

    [$code, $output] = checkInProject([
        'app/Kept.php'             => $call,
        'app/LegacyApi/Near.php'   => $call,
        'app/Legacy/Old.php'       => $call,
        'app/Legacy/Deep/Down.php' => $call,
    ], "--dir=app,app/Legacy --ignore='{$ignore}'");

    foreach (['Kept.php', 'Near.php', 'Old.php', 'Down.php'] as $file) {
        in_array($file, $found, true)
            ? expect($output)->toContain($file . ':')
            : expect($output)->not->toContain($file . ':');
    }

    expect($code)->toBe(1);
})->with([
    'a directory'         => ['app/Legacy', ['Kept.php', 'Near.php']],
    'a trailing slash'    => ['app/Legacy/', ['Kept.php', 'Near.php']],
    'a list'              => ['app/Legacy, app/LegacyApi', ['Kept.php']],
    'a missing directory' => ['Legacy', ['Kept.php', 'Near.php', 'Old.php', 'Down.php']],
    'an empty value'      => ['', ['Kept.php', 'Near.php', 'Old.php', 'Down.php']],
]);

it('takes "--exactly" with or without a value', function (string $flag) {
    [$code, $output] = checkInProject(['app/A.php' => "<?php\nds(1);\ndd(2);\n"], "--dir=app --text=dd {$flag}");

    expect($code)->toBe(1)->and($output)->toContain('A.php:3', 'Found 1 error / 1 file');
})->with(['--exactly', '--exactly=1']);

it('searches only the files changed in git with "--dirty"', function (string $flag, int $errors) {
    $git   = 'git -c user.name=t -c user.email=t@t ';
    $files = ['app/Clean.php' => "<?php\nds(1);\n", 'app/Before.php' => "<?php\n" . str_repeat("// same\n", 20)];

    [$code, $output] = checkInProject($files, "--dir=app {$flag}", function () use ($git): void {
        exec("git init -q && git add . && {$git} commit -q -m init && git mv app/Before.php app/After.php");
        file_put_contents('app/After.php', "ds(2);\n", FILE_APPEND);
        file_put_contents('app/with space.php', "<?php\nds(3);\n");
        file_put_contents('app/ação.php', "<?php\nds(4);\n");
    });

    expect($code)->toBe(1)->and($output)->toContain("Found {$errors} errors", 'After.php:', 'with space.php:', 'ação.php:');
})->with([
    'flag'       => ['--dirty', 3],
    'with value' => ['--dirty=1', 3],
    'off'        => ['--dirty=0', 4],
    'absent'     => ['', 4],
]);

it('fails with "--dirty" when git cannot list the changed files', function () {
    [$code, $output] = checkInProject(['app/A.php' => "<?php\nds(1);\n"], '--dir=app --dirty');

    expect($code)->toBe(1)
        ->and($output)->toContain('--dirty needs a git repository')
        ->not->toContain('SUCCESS');
});

it('passes with "--dirty" when the repository has no changes', function () {
    [$code, $output] = checkInProject(['app/A.php' => "<?php\nds(1);\n"], '--dir=app --dirty', function (): void {
        exec('git init -q && git add . && git -c user.name=t -c user.email=t@t commit -q -m init');
    });

    expect($code)->toBe(0)->and($output)->toContain('SUCCESS');
});

it('searches the "--extension" files with "--dirty" too', function (string $extension, array $found) {
    $files = ['app/new/a.js' => "ds(1)\n", 'app/new/b.blade.php' => "{{ ds(2) }}\n", 'app/new/C.php' => "<?php\nds(3);\n"];

    [$code, $output] = checkInProject($files, "--dir=app --dirty --extension='{$extension}'", function (): void {
        exec('git init -q');
    });

    expect($code)->toBe(1)->and($output)->toContain('/ ' . count($found) . ' file', ...$found);
})->with([
    'another one' => ['js', ['a.js:1']],
    'compound'    => ['blade.php', ['b.blade.php:1']],
    'with spaces' => ['php, js', ['a.js:1', 'b.blade.php:1', 'C.php:2']],
]);
