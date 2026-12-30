<?php

namespace LaraDumps\LaraDumpsCore\Actions;

final class GitDirtyFiles
{
    /**
     * @internal
     * Code snippet taken from laravel/pint
     * url: https://github.com/laravel/pint/pull/130
     */
    /**
     * @param  list<string>  $extensions
     * @return list<string>|null
     */
    public static function run(array $extensions): ?array
    {
        $null    = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $filters = array_map(static fn (string $extension): string => '*.' . $extension, $extensions);
        $process = @proc_open(['git', 'status', '--short', '--', ...$filters], [1 => ['pipe', 'w'], 2 => ['file', $null, 'w']], $pipes);

        if (!is_resource($process)) {
            return null;
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        if (proc_close($process) !== 0) {
            return null;
        }

        $lines = preg_split('/\R+/', $output, -1, PREG_SPLIT_NO_EMPTY);

        if ($lines === false) {
            return [];
        }

        $files = [];

        foreach ($lines as $file) {
            $path = self::extractDirtyPath($file);

            if ($path !== null) {
                $files[] = $path;
            }
        }

        return $files;
    }

    private static function extractDirtyPath(string $line): ?string
    {
        $fileName = substr($line, 3);
        $status   = substr($line, 0, 3);

        if ($status === '' || !str_ends_with($status, ' ')) {
            return null;
        }

        $status = trim($status);

        if ($status === 'D') {
            return null;
        }

        if (str_contains($status, 'R')) {
            $arrowPos = strpos($fileName, ' -> ');

            if ($arrowPos !== false) {
                $fileName = substr($fileName, $arrowPos + 4);
            }
        }

        if (str_starts_with($fileName, '"')) {
            $fileName = stripcslashes(substr($fileName, 1, -1));
        }

        $path = realpath(getcwd() . '/' . $fileName);

        return $path === false ? null : $path;
    }
}
