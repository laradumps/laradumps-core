<?php

namespace LaraDumps\LaraDumpsCore\Support;

class CheckCodeSnippet
{
    public string $contents;

    public string $file;

    public int $line;

    public string $realPath;

    public int $startLine;

    public function __construct(\SplFileInfo $file, int $line)
    {
        $ignitionPath = $_ENV['IGNITION_LOCAL_SITES_PATH'] ?? null;
        $realPath     = is_string($ignitionPath)
            ? $ignitionPath . DIRECTORY_SEPARATOR . str_replace(appBasePath(), '', (string) $file->getRealPath())
            : (string) $file->getRealPath();

        $this->line      = $line + 1;
        $this->startLine = max(0, $line - 1);
        $this->file      = $file->getRealPath();
        $this->realPath  = 'file:///' . $realPath;
        $this->contents  = $this->renderLines($line);
    }

    private function renderLines(int $line): string
    {
        $contents = '';

        $fileContents = file($this->file);

        if ($fileContents === false) {
            return $contents;
        }

        foreach ([$line - 2, $line - 1, $line, $line + 1, $line + 2] as $value) {
            if (isset($fileContents[$value])) {
                $contents .= htmlspecialchars(rtrim($fileContents[$value], "\n\r")) . PHP_EOL;
            }
        }

        return $contents;
    }
}
