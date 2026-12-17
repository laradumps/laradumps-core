<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Curl, Dispatcher, PayloadSenderInterface, RemoteAdapter};
use LaraDumps\LaraDumpsCore\Payloads\Payload;

afterEach(function () {
    Dispatcher::useRemote(null);
    Dispatcher::reset();
});

function fakeRemote(array &$sent): RemoteAdapter
{
    return new class ($sent) implements RemoteAdapter {
        public function __construct(private array &$sent)
        {
        }

        public function handle(array|Payload $payload): bool
        {
            return $this->handleMany([$payload]);
        }

        public function handleMany(array $payloads): bool
        {
            array_push($this->sent, ...$payloads);

            return true;
        }
    };
}

function dispatcherWithLocal(bool $up): Dispatcher
{
    return new class ($up) extends Dispatcher {
        public function __construct(private bool $up)
        {
        }

        protected function local(): PayloadSenderInterface
        {
            return new class ($this->up) implements PayloadSenderInterface {
                public function __construct(private bool $up)
                {
                }

                public function handle(array|Payload $payload): bool
                {
                    return $this->up;
                }
            };
        }
    };
}

it('only talks to the local app when no remote adapter is registered', function () {
    expect((new Dispatcher())->sender())->toBeInstanceOf(Curl::class);
});

it('keeps the local app while the registered adapter is not configured', function () {
    Dispatcher::useRemote(fn (): ?RemoteAdapter => null);

    expect((new Dispatcher())->sender())->toBeInstanceOf(Curl::class);
});

it('uses the registered adapter only when the local app does not answer', function () {
    $sent   = [];
    $remote = fakeRemote($sent);
    Dispatcher::useRemote(fn (): RemoteAdapter => $remote);

    dispatcherWithLocal(true)->handle(['type' => 'dump', 'id' => '1']);
    expect($sent)->toBe([]);

    dispatcherWithLocal(false)->handle(['type' => 'dump', 'id' => '2']);
    expect($sent)->toBe([['type' => 'dump', 'id' => '2']]);
});
