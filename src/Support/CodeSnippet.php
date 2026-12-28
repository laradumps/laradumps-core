<?php

namespace LaraDumps\LaraDumpsCore\Support;

use LaraDumps\LaraDumpsCore\Actions\Config;

class CodeSnippet
{
    public int $linesAbove;

    public int $linesBelow;

    /** @api */
    public function __construct(
        ?int $linesAbove = null,
        ?int $linesBelow = null,
        public ?int $traceLimit = null,
        private readonly bool $appOnly = false,
    ) {
        $above            = $linesAbove ?? Config::get('ui.code_snippet.above', 7);
        $below            = $linesBelow ?? Config::get('ui.code_snippet.below', 3);
        $this->linesAbove = is_int($above) ? $above : 7;
        $this->linesBelow = is_int($below) ? $below : 3;
    }

    /** @api */
    public function fromException(\Throwable $exception): array
    {
        return $this->getCodeSnippetFromTrace($exception->getTrace(), $exception->getFile(), $exception->getLine());
    }

    /** @api */
    public function fromDebugBacktrace(array $backtrace): array
    {
        return $this->getCodeSnippetFromTrace($backtrace);
    }

    private function getCodeSnippetFromTrace(array $trace, ?string $file = null, ?int $line = null): array
    {
        $traceContexts = [];

        if ($file !== null && $line !== null) {
            $traceContexts[] = [
                'file'    => $file,
                'line'    => $line,
                'snippet' => is_readable($file) ? $this->fromFileAndLine($file, $line) : [$line, 'File not found or not readable.'],
                'route'   => null,
            ];
        }

        $trace = $this->traceLimit !== null
            ? array_slice($trace, 0, $this->traceLimit)
            : $trace;

        foreach ($trace as $traceItem) {
            $context = $this->buildTraceContext($traceItem, $line);

            if ($context !== null) {
                $traceContexts[] = $context;
            }
        }

        return $this->attachCallerRoutes($traceContexts);
    }

    private function buildTraceContext(mixed $traceItem, ?int $fallbackLine): ?array
    {
        if (!is_array($traceItem)) {
            return null;
        }

        $traceFile = $traceItem['file'] ?? null;
        $traceLine = $traceItem['line'] ?? null;

        if (!is_string($traceFile) || !is_int($traceLine)) {
            return null;
        }

        $function = $traceItem['function'] ?? null;
        $class    = $traceItem['class'] ?? null;
        $func     = is_string($function) ? $function : '';
        $route    = is_string($class) ? $class . ':' . $func : $func;

        return [
            'file'    => $traceFile,
            'route'   => $route,
            'line'    => $traceLine,
            'snippet' => match (true) {
                $this->appOnly && str_contains(str_replace('\\', '/', $traceFile), '/vendor/') => [],
                is_readable($traceFile)                                                        => $this->fromFileAndLine($traceFile, $traceLine),
                default                                                                        => [$fallbackLine, 'File not found or not readable.'],
            },
        ];
    }

    private function attachCallerRoutes(array $traceContexts): array
    {
        if ($traceContexts === []) {
            return [];
        }

        $reorganizedContexts = [];
        $firstItem           = $traceContexts[0];

        for ($i = 1; $i < count($traceContexts); $i++) {
            $firstItem['route']    = $traceContexts[$i]['route'];
            $reorganizedContexts[] = $firstItem;
            $firstItem             = $traceContexts[$i];
        }

        $reorganizedContexts[] = $firstItem;

        return $reorganizedContexts;
    }

    public function fromFileAndLine(string $file, int $line): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);

        if ($lines === false || $lines === []) {
            return [];
        }

        $startLine = max(1, $line - $this->linesAbove);
        $endLine   = min(count($lines), $line + $this->linesBelow);

        $extractedLines = array_slice($lines, $startLine - 1, $endLine - $startLine + 1);

        $keys = range($startLine, $endLine);

        if (count($keys) !== count($extractedLines)) {
            return [];
        }

        return array_combine($keys, $extractedLines);
    }
}
