<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Dispatcher;

/**
 * Waits for the desktop app to release a `ds()->pause()` lock. Execution goes on when the user presses Continue,
 * when the timeout passes, or when the app stops answering, so a closed app never holds a request.
 */
final class Pause
{
    public const int DEFAULT_TIMEOUT = 300;

    public const int MAX_TIMEOUT = 3600;

    /** Misses in a row (app closed, refused, wrong token) before giving up. */
    private const int MAX_MISSES = 3;

    /** Time between two polls of the app. */
    public static int $intervalMs = 250;

    /**
     * Replaced by tests, so a wait does not sleep.
     *
     * @var (\Closure(int): void)|null
     */
    public static ?\Closure $sleep = null;

    /**
     * Replaced by tests, to move time on.
     *
     * @var (\Closure(): float)|null
     */
    public static ?\Closure $clock = null;

    public static function timeout(int $seconds): int
    {
        return max(1, min($seconds, self::MAX_TIMEOUT));
    }

    /** @return int how many times the app was asked */
    public static function wait(Curl $curl, string $lock, int $timeout): int
    {
        $deadline = self::now() + self::timeout($timeout);
        $misses   = 0;
        $asked    = 0;

        while (self::now() < $deadline) {
            $active = $curl->lockActive($lock);
            $asked++;

            if ($active === false) {
                return $asked;
            }

            $misses = $active === null ? $misses + 1 : 0;

            if ($misses >= self::MAX_MISSES) {
                return $asked;
            }

            self::sleep(self::$intervalMs);
        }

        return $asked;
    }

    /** @api Used by tests. */
    public static function reset(): void
    {
        self::$intervalMs = 250;
        self::$sleep      = null;
        self::$clock      = null;
    }

    private static function now(): float
    {
        return self::$clock instanceof \Closure ? (self::$clock)() : microtime(true);
    }

    private static function sleep(int $ms): void
    {
        if (self::$sleep instanceof \Closure) {
            (self::$sleep)($ms);

            return;
        }

        usleep($ms * 1000);
    }
}
