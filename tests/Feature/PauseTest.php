<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Curl, Pause};
use LaraDumps\LaraDumpsCore\LaraDumps;

/** Curl that accepts (or refuses) the pause item and answers the lock polls from a script. */
function pauseCurl(array $answers, bool $accepted = true): Curl
{
    return new class ($answers, $accepted) extends Curl {
        public array $sent = [];

        public array $polled = [];

        public function __construct(private array $answers, private bool $accepted)
        {
        }

        public function handle(array|\LaraDumps\LaraDumpsCore\Payloads\Payload $payload): bool
        {
            $this->sent[] = $payload;

            return $this->accepted;
        }

        public function lockActive(string $lock): ?bool
        {
            $this->polled[] = $lock;

            return array_key_exists(0, $this->answers) ? array_shift($this->answers) : true;
        }
    };
}

function pausing(Curl $curl): LaraDumps
{
    return new class ($curl) extends LaraDumps {
        public function __construct(private Curl $curl)
        {
            parent::__construct();
        }

        protected function pauseSender(): Curl
        {
            return $this->curl;
        }
    };
}

beforeEach(function () {
    Curl::reset();
    $this->slept  = 0;
    $this->now    = 1000.0;
    Pause::$clock = fn (): float => $this->now;
    Pause::$sleep = function (int $ms) {
        $this->slept += $ms;
        $this->now += $ms / 1000;
    };
});

afterEach(function () {
    Pause::reset();
    Curl::reset();
});

it('sends a pause item with a lock and waits until the app releases it', function () {
    $curl = pauseCurl([true, true, false]);

    $ld = pausing($curl);
    expect($ld->pause(60))->toBe($ld);

    $item = $curl->sent[0];
    expect($curl->sent)->toHaveCount(1)
        ->and($item['type'])->toBe('pause')
        ->and($item['body']['timeout'])->toBe(60)
        ->and($item['body']['lock'])->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($curl->polled)->toBe(array_fill(0, 3, $item['body']['lock']))
        ->and($this->slept)->toBe(500);
});

it('does not wait when the app did not take the pause', function () {
    $curl = pauseCurl([true], accepted: false);

    pausing($curl)->pause();

    expect($curl->sent)->toHaveCount(1)
        ->and($curl->polled)->toBe([]);
});

it('goes on when the app stops answering', function () {
    $curl = pauseCurl([true, null, null, null, true]);

    pausing($curl)->pause();

    expect($curl->polled)->toHaveCount(4);
});

it('goes on at the timeout, and clamps the timeout between 1 second and 1 hour', function () {
    $curl = pauseCurl([]);

    pausing($curl)->pause(2);

    expect(count($curl->polled))->toBe(8) // 2 s at 250 ms
        ->and(Pause::timeout(0))->toBe(1)
        ->and(Pause::timeout(99999))->toBe(3600)
        ->and($curl->sent[0]['body']['timeout'])->toBe(2);
});

it('asks the app for the lock on the same host it sends dumps to', function () {
    $curl = new class () extends Curl {
        public array $urls = [];

        public ?array $reply = null;

        protected function fetch(string $url): ?array
        {
            $this->urls[] = $url;

            return $this->reply;
        }
    };

    expect($curl->lockActive('0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4'))->toBeNull();
    expect($curl->urls[0])->toEndWith('/v5/locks/0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4');

    $curl->reply = ['active' => true];
    expect($curl->lockActive('0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4'))->toBeTrue();

    $curl->reply = ['active' => false];
    expect($curl->lockActive('0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4'))->toBeFalse();

    $curl->reply = [];
    expect($curl->lockActive('0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4'))->toBeFalse();

    expect($curl->lockActive('../../etc/passwd'))->toBeFalse()
        ->and($curl->urls)->toHaveCount(4);
});

it('treats a closed app as no answer', function () {
    $curl = new class () extends Curl {
        public function lockOn(string $url): ?array
        {
            return $this->fetch($url);
        }
    };

    expect($curl->lockOn('127.0.0.1:1/v5/locks/0b8f1c2e-3d4a-4b5c-8d6e-7f8091a2b3c4'))->toBeNull();
});

it('never pauses in tests, also when app.in_testing sends the dumps', function () {
    $ld = new class () extends LaraDumps {
        public function sender(): ?Curl
        {
            return $this->pauseSender();
        }
    };

    expect($ld->sender())->toBeNull()
        ->and($ld->pause())->toBe($ld)
        ->and($this->slept)->toBe(0);
});
