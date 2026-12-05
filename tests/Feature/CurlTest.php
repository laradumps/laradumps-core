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
function countingCurl(bool $refused = true): Curl
{
    return new class ($refused) extends Curl {
        public int $calls = 0;

        public function __construct(private bool $refused)
        {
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

it('stops sending once no host is reachable, so a closed app costs one attempt and not one per dump', function () {
    $curl = countingCurl();

    $start = microtime(true);

    for ($i = 0; $i < 50; $i++) {
        expect($curl->handle(['i' => $i]))->toBeFalse();
    }

    expect($curl->calls)->toBe(2) // primary and secondary, once
        ->and(microtime(true) - $start)->toBeLessThan(0.2);
});

it('tries again after the retry window', function () {
    $curl = countingCurl();

    $curl->handle([]);
    (new ReflectionProperty(Curl::class, 'downUntil'))->setValue(null, time() - 1);
    $curl->handle([]);

    expect($curl->calls)->toBe(4);
});

it('keeps sending when the app answers, even with a bad answer', function () {
    $curl = countingCurl(refused: false);

    for ($i = 0; $i < 3; $i++) {
        $curl->handle([]);
    }

    expect($curl->calls)->toBe(6);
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
