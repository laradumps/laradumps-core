<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Dispatcher;

final class FallbackHost
{
    private const string DOCKER_HOST = 'host.docker.internal';

    public static function usable(mixed $host, string $osFamily = PHP_OS_FAMILY): bool
    {
        return is_string($host) && $host !== '' && ($host !== self::DOCKER_HOST || !in_array($osFamily, ['Darwin', 'Windows'], true));
    }
}
