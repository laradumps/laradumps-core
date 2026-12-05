<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Capture, Dispatcher, PayloadSenderInterface};
use LaraDumps\LaraDumpsCore\Payloads\Payload;

afterEach(function () {
    Dispatcher::reset();
});

it('receives every payload through a registered capture sink', function () {
    $received = [];
    Capture::addSink(function (array $payload) use (&$received) {
        $received[] = $payload;
    });

    $mockSender = new class () implements PayloadSenderInterface {
        public function handle(Payload|array $payload): bool
        {
            return true;
        }
    };

    $dispatcher = new class ($mockSender) extends Dispatcher {
        public function __construct(private PayloadSenderInterface $mock)
        {
        }

        public function sender(): PayloadSenderInterface
        {
            return $this->mock;
        }
    };

    $payload = ['id' => '123', 'type' => 'dump', 'content' => 'hello'];
    $dispatcher->handle($payload);

    expect($received)->toHaveCount(1)
        ->and($received[0])->toBe($payload);
});

it('does not stop sending when a capture sink throws', function () {
    Capture::addSink(function (array $payload) {
        throw new RuntimeException('Sink failure');
    });

    $sent       = false;
    $mockSender = new class ($sent) implements PayloadSenderInterface {
        public function __construct(public bool &$sent)
        {
        }

        public function handle(Payload|array $payload): bool
        {
            $this->sent = true;

            return true;
        }
    };

    $dispatcher = new class ($mockSender) extends Dispatcher {
        public function __construct(private PayloadSenderInterface $mock)
        {
        }

        public function sender(): PayloadSenderInterface
        {
            return $this->mock;
        }
    };

    $result = $dispatcher->handle(['id' => '456']);

    expect($result)->toBeTrue()
        ->and($sent)->toBeTrue();
});
