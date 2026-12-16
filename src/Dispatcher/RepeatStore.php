<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Dispatcher;

final class RepeatStore
{
    public const int TTL = 3600;

    private const int MAX_SEEN = 2000;

    /** @var array<string, true> */
    private static array $seen = [];

    private static ?bool $supported = null;

    public static function supported(): bool
    {
        return self::$supported ??= is_file(self::flag());
    }

    public static function support(bool $supported): void
    {
        if (self::supported() === $supported) {
            return;
        }

        self::$supported = $supported;

        if ($supported) {
            @touch(self::flag());
        } elseif (is_file(self::flag())) {
            @unlink(self::flag());
        }
    }

    public static function seen(string $fp): bool
    {
        $marker = self::marker($fp);

        if (!isset(self::$seen[$fp])) {
            $mtime = @filemtime($marker);

            if ($mtime === false || $mtime < time() - self::TTL) {
                return false;
            }

            self::$seen[$fp] = true;
        }

        @touch($marker);

        return true;
    }

    public static function remember(string $fp): void
    {
        if (count(self::$seen) >= self::MAX_SEEN) {
            self::$seen = [];
        }

        self::$seen[$fp] = true;

        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0o777, true);
        }

        @touch(self::marker($fp));
    }

    /** @api */
    public static function forget(): void
    {
        self::$seen      = [];
        self::$supported = null;
    }

    /** @api */
    public static function reset(): void
    {
        self::forget();

        if (is_file(self::flag())) {
            @unlink(self::flag());
        }

        $markers = glob(self::dir() . DIRECTORY_SEPARATOR . '*');

        foreach (is_array($markers) ? $markers : [] as $marker) {
            @unlink($marker);
        }
    }

    private static function dir(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'laradumps-seen';
    }

    private static function marker(string $fp): string
    {
        return self::dir() . DIRECTORY_SEPARATOR . $fp;
    }

    private static function flag(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'laradumps-repeat-v5';
    }
}
