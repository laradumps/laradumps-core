<?php

use LaraDumps\LaraDumps\LaraDumps as LaravelLaraDumps;
use LaraDumps\LaraDumpsCore\Actions\{Config, VariableParser};
use LaraDumps\LaraDumpsCore\LaraDumps;

if (!function_exists('appBasePath')) {
    function appBasePath(): string
    {
        $pwd = resolveAppPwd();

        if ($pwd === '') {
            return DIRECTORY_SEPARATOR;
        }

        $resolved = realpath($pwd);
        $basePath = rtrim($resolved !== false ? $resolved : $pwd, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        foreach (['public', 'pub', 'wp-admin', 'web'] as $dir) {
            $suffix = DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR;

            if (str_ends_with($basePath, $suffix)) {
                return substr($basePath, 0, -strlen($suffix)) . DIRECTORY_SEPARATOR;
            }
        }

        return $basePath;
    }
}

if (!function_exists('resolveAppPwd')) {
    function resolveAppPwd(): string
    {
        if ((defined('LARAVEL_START') || isset($_SERVER['LARAVEL_OCTANE'])) && function_exists('app')) {
            return app()->basePath(); // @codeCoverageIgnore
        }

        $cwd = getcwd();

        return $cwd !== false ? $cwd : '';
    }
}

if (!function_exists('ds')) {
    function ds(mixed ...$args): LaraDumps|LaravelLaraDumps
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $file  = $trace['file'] ?? 'unknown';
        $line  = $trace['line'] ?? 0;

        $sendRequest = function (array $args, LaraDumps $instance) use ($file, $line): void {
            $instance->setPassValues($args);

            if ($args === []) {
                return;
            }

            if (Config::get('ui.grouped_dumps', false) === true && count($args) > 1) {
                $instance->writeGrouped($args, $file, $line);

                return;
            }

            $varInfos = VariableParser::parse($file, $line, count($args));

            foreach ($args as $i => $arg) {
                $varName = $varInfos[$i]['name'] ?? null;
                $instance->write($arg, variableName: $varName);
            }
        };

        if (class_exists(LaravelLaraDumps::class) && function_exists('app')) {
            // @codeCoverageIgnoreStart
            $instance = app(LaravelLaraDumps::class);

            $sendRequest($args, $instance);

            return $instance;
            // @codeCoverageIgnoreEnd
        }

        $instance = new LaraDumps();

        $sendRequest($args, $instance);

        return $instance;
    }
}

if (!function_exists('phpinfo')) {
    function phpinfo(): LaraDumps
    {
        return ds()->phpinfo();
    }
}

if (!function_exists('dsd')) {
    /**
     * @codeCoverageIgnore
     */
    function dsd(mixed ...$args): void
    {
        $trace    = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $file     = $trace['file'] ?? 'unknown';
        $line     = $trace['line'] ?? 0;
        $instance = new LaraDumps();

        if (Config::get('ui.grouped_dumps', false) === true && count($args) > 1) {
            $instance->writeGrouped($args, $file, $line);
        } else {
            $varInfos = VariableParser::parse($file, $line, count($args));

            foreach ($args as $i => $arg) {
                $instance->write($arg, variableName: $varInfos[$i]['name'] ?? null);
            }
        }

        die();
    }
}

if (!function_exists('dsq')) {
    function dsq(mixed ...$args): void
    {
        $trace    = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        $file     = $trace['file'] ?? 'unknown';
        $line     = $trace['line'] ?? 0;
        $instance = new LaraDumps();

        if ($args === []) {
            return;
        }

        if (Config::get('ui.grouped_dumps', false) === true && count($args) > 1) {
            $instance->writeGrouped($args, $file, $line);

            return;
        }

        $varInfos = VariableParser::parse($file, $line, count($args));

        foreach ($args as $i => $arg) {
            $instance->write($arg, autoInvokeApp: false, variableName: $varInfos[$i]['name'] ?? null);
        }
    }
}

if (!function_exists('runningInTest')) {
    function runningInTest(): bool
    {
        if (PHP_SAPI !== 'cli') {
            return false; // @codeCoverageIgnore
        }

        $argv  = $_SERVER['argv'] ?? [];
        $entry = is_array($argv) && is_string($argv[0] ?? null) ? $argv[0] : '';

        return str_contains($entry, 'phpunit') || str_contains($entry, 'pest');
    }
}
