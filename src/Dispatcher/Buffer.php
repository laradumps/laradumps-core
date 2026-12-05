<?php

namespace LaraDumps\LaraDumpsCore\Dispatcher;

/**
 * Holds observer payloads (queries, cache, gate, jobs, logs...) and sends them as one v5 frame, so a request with
 * 300 queries costs a handful of HTTP posts instead of 300. A user's ds() is never held: it flushes this first, which
 * keeps the order the app shows. Flushes at 100 items, after 250 ms, at the end of the request, job or command.
 */
final class Buffer
{
    public const int MAX_ITEMS = 100;

    public const float MAX_SECONDS = 0.25;

    /** @var list<array<mixed>> */
    private static array $items = [];

    private static float $oldestAt = 0.0;

    private static bool $flushing = false;

    private static bool $shutdownRegistered = false;

    /** @param array<mixed> $payload */
    public static function push(array $payload): void
    {
        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static fn () => self::flush());
        }

        Capture::record($payload);

        if (self::$items === []) {
            self::$oldestAt = microtime(true);
        }

        self::$items[] = $payload;

        if (count(self::$items) >= self::MAX_ITEMS || microtime(true) - self::$oldestAt >= self::MAX_SECONDS) {
            self::flush();
        }
    }

    public static function flush(): void
    {
        if (self::$flushing || self::$items === []) {
            return;
        }

        self::$flushing = true;
        $items          = self::$items;
        self::$items    = [];

        try {
            (new Dispatcher())->handleMany($items, capture: false);
        } catch (\Throwable) {
            // A dump never breaks the app.
        } finally {
            self::$flushing = false;
        }
    }

    /**
     * @api
     *
     * @return list<array<mixed>>
     */
    public static function pending(): array
    {
        return self::$items;
    }

    /** @api */
    public static function reset(): void
    {
        self::$items    = [];
        self::$flushing = false;
    }

    /** @api */
    public static function listen(object $app): void
    {
        if (method_exists($app, 'terminating')) {
            $app->terminating(static fn () => self::flush());
        }

        if (!class_exists(\Illuminate\Support\Facades\Event::class)) {
            return;
        }

        try {
            \Illuminate\Support\Facades\Event::listen([
                'Laravel\Octane\Events\RequestTerminated',
                'Illuminate\Queue\Events\JobProcessed',
                'Illuminate\Queue\Events\JobFailed',
                'Illuminate\Queue\Events\JobReleasedAfterException',
                'Illuminate\Queue\Events\WorkerStopping',
                'Illuminate\Console\Events\CommandFinished',
            ], static fn () => self::flush());
        } catch (\Throwable) {
            // The shutdown flush still runs.
        }
    }
}
