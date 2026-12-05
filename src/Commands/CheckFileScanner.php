<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Commands;

use LaraDumps\LaraDumpsCore\Support\CheckCodeSnippet;
use Symfony\Component\Finder\Finder;

final class CheckFileScanner
{
    /**
     * @param  list<string>  $directories
     * @param  list<string>  $extensions
     */
    public static function buildFinder(array $directories, array $extensions): Finder
    {
        $finder = (new Finder())->files()
            ->ignoreVCS(true)
            ->exclude('node_modules')
            ->in($directories);

        foreach ($extensions as $extension) {
            $finder->name('*.' . $extension);
        }

        return $finder;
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
