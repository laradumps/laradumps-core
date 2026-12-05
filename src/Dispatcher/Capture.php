<?php

namespace LaraDumps\LaraDumpsCore\Dispatcher;

use Closure;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

final class Capture
{
    /** @var array<string, Closure(array<string, mixed>): void> */
    private static array $sinks = [];

    /** @var null|Closure(Payload): array<string, mixed> */
    private static ?Closure $context = null;

    /**
     * @api
     *
     * @param  Closure(array<string, mixed>): void  $sink
     */
    public static function addSink(Closure $sink, ?string $key = null): void
    {
        self::$sinks[$key ?? "sink:" . spl_object_id($sink)] = $sink;
    }

    /** @api */
    public static function context(?Closure $provider): void
    {
        self::$context = $provider;
    }

    /** @return array<string, mixed> */
    public static function item(Payload $payload): array
    {
        $item = $payload->toArray();

        if (self::$context instanceof \Closure) {
            $extra = (self::$context)($payload);

            foreach ($extra as $key => $value) {
                if ($value !== null) {
                    $item[$key] = $value;
                }
            }
        }

        return $item;
    }

    /** @param array<string, mixed> $item */
    public static function record(array $item): void
    {
        foreach (self::$sinks as $sink) {
            try {
                $sink($item);
            } catch (\Throwable) {
            }
        }
    }

    /** @api */
    public static function onlySink(string $key): bool
    {
        return count(self::$sinks) === 1 && isset(self::$sinks[$key]);
    }

    public static function reset(): void
    {
        self::$sinks   = [];
        self::$context = null;
    }
}
