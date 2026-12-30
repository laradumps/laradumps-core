<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Commands;

use LaraDumps\LaraDumpsCore\Support\CheckCodeSnippet;

final class CheckFileScanner
{
    private const array IGNORED_DIRECTORIES = ['node_modules', '_svn', 'CVS', '_darcs'];

    /**
     * @param  list<string>  $directories
     * @param  list<string>  $extensions
     * @param  list<string>  $ignoredDirectories
     * @return list<\SplFileInfo>
     */
    public static function findFiles(array $directories, array $extensions, array $ignoredDirectories = []): array
    {
        $files   = [];
        $ignored = array_filter(array_map(realpath(...), $ignoredDirectories), is_string(...));
        $roots   = array_merge(...array_map(self::resolveDirectory(...), $directories));

        foreach (array_filter($roots, static fn (string $root): bool => !self::isInside($root, $ignored)) as $directory) {
            $tree = new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $entry): bool => !str_starts_with($entry->getFilename(), '.')
                    && (!$entry->isDir() || !self::isSkipped($entry, $ignored)),
            );

            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator($tree) as $file) {
                if ($file->isFile() && self::hasExtension($file->getFilename(), $extensions)) {
                    $files[] = $file;
                }
            }
        }

        return $files;
    }

    /** @param array<string> $ignored */
    private static function isSkipped(\SplFileInfo $directory, array $ignored): bool
    {
        return in_array($directory->getFilename(), self::IGNORED_DIRECTORIES, true) || self::isInside($directory->getPathname(), $ignored);
    }

    /** @param array<string> $directories */
    private static function isInside(string $path, array $directories): bool
    {
        $realPath = realpath($path) . DIRECTORY_SEPARATOR;

        foreach ($directories as $directory) {
            if (str_starts_with($realPath, $directory . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function resolveDirectory(string $directory): array
    {
        if (is_dir($directory)) {
            return [$directory];
        }

        $matches = glob($directory, GLOB_ONLYDIR | (defined('GLOB_BRACE') ? GLOB_BRACE : 0));

        if ($matches === false || $matches === []) {
            throw new \InvalidArgumentException(sprintf('The "%s" directory does not exist.', $directory));
        }

        return $matches;
    }

    /** @param list<string> $extensions */
    private static function hasExtension(string $filename, array $extensions): bool
    {
        foreach ($extensions as $extension) {
            if (fnmatch('*.' . $extension, $filename)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $dirtyFiles
     * @param  list<string>  $filesToIgnore
     * @param  list<string>  $textToIgnore
     * @param  list<string>  $searchPatterns
     * @return list<CheckCodeSnippet>
     */
    public static function scanFile(
        \SplFileInfo $file,
        array $dirtyFiles,
        array $filesToIgnore,
        array $textToIgnore,
        array $searchPatterns,
        bool $stopOnFirst,
        callable $onAdvance,
    ): array {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            return [];
        }

        if (($dirtyFiles !== [] && !in_array($realPath, $dirtyFiles, true)) || in_array($realPath, $filesToIgnore, true)) {
            return [];
        }

        $onAdvance();
        $contents = file($realPath);

        if ($contents === false) {
            return [];
        }

        return self::collectLineMatches($file, $contents, $textToIgnore, $searchPatterns, $stopOnFirst);
    }

    /**
     * @param  list<string>  $contents
     * @param  list<string>  $textToIgnore
     * @param  list<string>  $searchPatterns
     * @return list<CheckCodeSnippet>
     */
    private static function collectLineMatches(
        \SplFileInfo $file,
        array $contents,
        array $textToIgnore,
        array $searchPatterns,
        bool $stopOnFirst,
    ): array {
        $matches = [];

        foreach ($contents as $line => $lineContent) {
            if (!self::lineContainsMatch($lineContent, $searchPatterns) || self::lineIsIgnored($lineContent, $textToIgnore)) {
                continue;
            }

            $matches[] = new CheckCodeSnippet($file, $line);

            if ($stopOnFirst) {
                break;
            }
        }

        return $matches;
    }

    /** @param list<string> $textToIgnore */
    private static function lineIsIgnored(string $lineContent, array $textToIgnore): bool
    {
        $lowerLine = strtolower($lineContent);

        foreach ($textToIgnore as $text) {
            if (str_contains($lowerLine, strtolower($text))) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $searchPatterns */
    private static function lineContainsMatch(string $lineContent, array $searchPatterns): bool
    {
        foreach ($searchPatterns as $search) {
            if (preg_match('/' . ltrim($search) . '/', $lineContent) === 1) {
                return true;
            }
        }

        return false;
    }
}
