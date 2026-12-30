<?php

use LaraDumps\LaraDumpsCore\Actions\GitDirtyFiles;

it('lists the changed php files of the git repository it runs in, without deleted ones', function () {
    $cwd = getcwd();
    $dir = sys_get_temp_dir() . '/laradumps_git_' . uniqid();
    mkdir($dir);
    chdir($dir);

    try {
        exec('git init -q && git -c user.name=t -c user.email=t@t commit -q --allow-empty -m init');
        file_put_contents("$dir/kept.php", '<?php');
        file_put_contents("$dir/gone.php", '<?php');
        file_put_contents("$dir/notes.txt", 'x');
        exec('git add gone.php && git -c user.name=t -c user.email=t@t commit -q -m gone && rm gone.php');

        expect(GitDirtyFiles::run(['php']))->toBe([realpath('kept.php')]);
    } finally {
        chdir($cwd);
        exec('rm -rf ' . escapeshellarg($dir));
    }
});

it('returns null outside a git repository', function () {
    $cwd = getcwd();
    $dir = sys_get_temp_dir() . '/laradumps_nogit_' . uniqid();
    mkdir($dir);
    chdir($dir);

    try {
        expect(GitDirtyFiles::run(['php']))->toBeNull();
    } finally {
        chdir($cwd);
        rmdir($dir);
    }
});
