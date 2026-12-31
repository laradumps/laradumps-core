<?php

namespace LaraDumps\LaraDumpsCore\Support;

/** @api */
final readonly class Frame
{
    private const array ENTRY_POINTS = ['artisan', 'please'];

    private const string QUEUED_CLOSURE = 'laravel-serializable-closure://';

    public function __construct(
        public string $file,
        public int $line,
        public ?string $class = null,
        public ?string $function = null,
    ) {
    }

    /** @return list<self> */
    public static function ofApp(string $basePath = ''): array
    {
        $vendor = rtrim(str_replace('\\', '/', $basePath), '/') . '/vendor';
        $calls  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $frames = [];

        foreach ($calls as $depth => $call) {
            if (!isset($call['file'], $call['line']) || !self::belongsToApp($call['file'], $vendor)) {
                continue;
            }

            $queued   = str_starts_with($call['file'], self::QUEUED_CLOSURE);
            $frames[] = new self(
                file: $queued ? self::QUEUED_CLOSURE . 'function()' : $call['file'],
                line: $queued ? $call['line'] - 1 : $call['line'],
                class: $calls[$depth + 1]['class'] ?? null,
                function: $calls[$depth + 1]['function'] ?? null,
            );
        }

        return $frames;
    }

    private static function belongsToApp(string $file, string $vendor): bool
    {
        $path = str_replace('\\', '/', $file);

        return !str_starts_with($path, $vendor) && !in_array(basename($path), self::ENTRY_POINTS, true);
    }
}
