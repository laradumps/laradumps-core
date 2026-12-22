<?php

use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\Curl;

beforeEach(function () {
    Curl::reset();
    Config::sendInTests(true);
});

afterEach(function () {
    Curl::reset();
    Config::sendInTests(false);
});

/** Curl that counts sends; `$refused` sends to a closed local port (real transport failure), otherwise fakes a bad answer. */
function countingCurl(bool $refused = true, bool $nativeDesktop = false): Curl
{
    return new class ($refused, $nativeDesktop) extends Curl {
        public int $calls = 0;

        public function __construct(private bool $refused, private bool $nativeDesktop)
        {
        }

        protected function osFamily(): string
        {
            return $this->nativeDesktop ? 'Darwin' : 'Linux';
        }

        public function dispatch(string $url, string $payloadString): bool
        {
            $this->calls++;

            if ($this->refused) {
                return parent::dispatch('127.0.0.1:1/api/dumps', $payloadString);
            }

            $this->unreachable = false;

            return false;
        }
    };
}

function withDockerFallback(callable $fn): void
{
    withTempConfig(['app' => ['in_testing' => true, 'fallback_host' => 'host.docker.internal']], $fn);
}

it('stops sending once no host is reachable, so a closed app costs one attempt and not one per dump', function () {
    withDockerFallback(function () {
        $curl = countingCurl();

        $start = microtime(true);

        for ($i = 0; $i < 50; $i++) {
            expect($curl->handle(['i' => $i]))->toBeFalse();
        }

        expect($curl->calls)->toBe(2) // primary and secondary, once
            ->and(microtime(true) - $start)->toBeLessThan(0.2);
    });
});

it('tries again after the retry window', function () {
    withDockerFallback(function () {
        $curl = countingCurl();

        $curl->handle([]);
        (new ReflectionProperty(Curl::class, 'downUntil'))->setValue(null, time() - 1);
        $curl->handle([]);

        expect($curl->calls)->toBe(4);
    });
});

it('keeps sending when the app answers, even with a bad answer', function () {
    withDockerFallback(function () {
        $curl = countingCurl(refused: false);

        for ($i = 0; $i < 3; $i++) {
            $curl->handle([]);
        }

        expect($curl->calls)->toBe(6);
    });
});

it('tells once that an app without /v5/ingest is too old, and sends nothing else', function () {
    $curl = new class () extends Curl {
        public array $urls = [];

        public function dispatch(string $url, string $payloadString): bool
        {
            $this->urls[]   = $url;
            $this->notFound = true;

            return false;
        }
    };

    $log      = tempnam(sys_get_temp_dir(), 'ld');
    $previous = ini_set('error_log', (string) $log);

    try {
        expect($curl->handle(['id' => 'a', 'type' => 'dump']))->toBeFalse()
            ->and($curl->handle(['id' => 'b', 'type' => 'dump']))->toBeFalse();

        (new ReflectionProperty(Curl::class, 'outdatedApp'))->setValue(null, false);
        (new ReflectionProperty(Curl::class, 'downUntil'))->setValue(null, 0);

        expect($curl->handle(['id' => 'c', 'type' => 'dump']))->toBeFalse();
    } finally {
        ini_set('error_log', (string) $previous);
    }

    expect($curl->urls)->each->toEndWith('/v5/ingest')
        ->and(substr_count((string) file_get_contents((string) $log), 'older than this package'))->toBe(1);

    unlink((string) $log);
});

it('sends app.token, or the app default when laradumps.yaml has none', function () {
    $curl = new class () extends Curl {
        public function headersForTest(): array
        {
            return $this->headers();
        }
    };

    $tokenHeader = function (array $app) use ($curl): string {
        $header = '';
        withTempConfig(['app' => ['in_testing' => true] + $app], function () use ($curl, &$header) {
            $header = $curl->headersForTest()[1];
        });

        return $header;
    };

    expect($tokenHeader([]))->toBe('X-LaraDumps-Token: 123456')
        ->and($tokenHeader(['token' => null]))->toBe('X-LaraDumps-Token: 123456')
        ->and($tokenHeader(['token' => 'abc123']))->toBe('X-LaraDumps-Token: abc123')
        ->and($tokenHeader(['token' => 987654]))->toBe('X-LaraDumps-Token: 987654');
});

it('does not try the app in tests unless something asks to send', function () {
    Config::sendInTests(false);
    $curl = countingCurl();

    expect($curl->handle(['i' => 1]))->toBeFalse()
        ->and($curl->calls)->toBe(0);

    Config::sendInTests(true);

    expect($curl->handle(['i' => 2]))->toBeFalse()
        ->and($curl->calls)->toBeGreaterThan(0);
});

it('skips the Docker host on macOS and Windows PHP, where the app answers on 127.0.0.1', function () {
    $attempts = function (string $fallback, bool $nativeDesktop): int {
        $calls = 0;
        withTempConfig(['app' => ['in_testing' => true, 'fallback_host' => $fallback]], function () use ($nativeDesktop, &$calls) {
            Curl::reset();
            $curl = countingCurl(nativeDesktop: $nativeDesktop);
            $curl->handle([]);
            $curl->handle([]);
            $calls = $curl->calls;
        });

        return $calls;
    };

    expect($attempts('host.docker.internal', nativeDesktop: true))->toBe(1)
        ->and($attempts('host.docker.internal', nativeDesktop: false))->toBe(2)
        ->and($attempts('192.168.1.20', nativeDesktop: true))->toBe(2)
        ->and($attempts('', nativeDesktop: false))->toBe(1);
});

it('keeps the Docker host for PHP in Linux, where containers, VMs and WSL need it', function () {
    expect(LaraDumps\LaraDumpsCore\Dispatcher\FallbackHost::usable('host.docker.internal', 'Linux'))->toBeTrue()
        ->and(LaraDumps\LaraDumpsCore\Dispatcher\FallbackHost::usable('host.docker.internal', 'Windows'))->toBeFalse()
        ->and(LaraDumps\LaraDumpsCore\Dispatcher\FallbackHost::usable(null, 'Linux'))->toBeFalse();
});

it('talks to the app directly even when the environment sets a proxy', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $proxy  = 'http://' . stream_socket_get_name($server, false);
    $before = getenv('http_proxy');

    putenv('http_proxy=' . $proxy);

    try {
        (new Curl())->dispatch('http://203.0.113.1:9191/v5/ingest', '{}');

        $read = [$server];
        $none = null;

        expect(stream_select($read, $none, $none, 0))->toBe(0);
    } finally {
        putenv($before === false ? 'http_proxy' : 'http_proxy=' . $before);
        fclose($server);
    }
});
