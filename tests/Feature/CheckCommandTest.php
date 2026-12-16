<?php

use LaraDumps\LaraDumpsCore\Commands\{CheckCommand, CheckFileScanner};
use Symfony\Component\Console\Application;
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
