<?php

use LaraDumps\LaraDumpsCore\Dispatcher\{Capture, Dispatcher, PayloadSenderInterface};
use LaraDumps\LaraDumpsCore\Payloads\{ItemPayload, Payload};

afterEach(function () {
    Dispatcher::reset();
});

it('captures one canonical item for every destination', function () {
    $lens = [];
    $file = [];

    Capture::addSink(function (array $item) use (&$lens) {
        $lens[] = $item;
    });
    Capture::addSink(function (array $item) use (&$file) {
        $file[] = $item;
    });

    $sent   = [];
    $sender = new class ($sent) implements PayloadSenderInterface {
        private array $sent;

        public function __construct(array &$sent)
        {
            $this->sent = &$sent;
        }

        public function handle(Payload|array $payload): bool
        {
            $this->sent[] = $payload;

            return true;
        }
    };

    $dispatcher = new class ($sender) extends Dispatcher {
        public function __construct(private PayloadSenderInterface $mock)
        {
        }

        public function sender(): PayloadSenderInterface
        {
            return $this->mock;
        }
    };

    $item = Capture::item(new ItemPayload('cache', ['op' => 'hit']));
    $dispatcher->handle($item);

    expect($lens)->toBe([$item])
        ->and($file)->toBe([$item])
        ->and($sent)->toBe([$item]);
});

it('adds the package context before any destination sees the item', function () {
    Capture::context(function (Payload $payload): array {
        return $payload->type() === 'jobs'
            ? []
            : ['job' => ['job_id' => 'job_1', 'display_name' => 'SendInvoice']];
    });

    $seen = [];
    Capture::addSink(function (array $item) use (&$seen) {
        $seen[] = $item;
    });

    $sent   = [];
    $sender = new class ($sent) implements PayloadSenderInterface {
        private array $sent;

        public function __construct(array &$sent)
        {
            $this->sent = &$sent;
        }

        public function handle(Payload|array $payload): bool
        {
            $this->sent[] = $payload;

            return true;
        }
    };

    $dispatcher = new class ($sender) extends Dispatcher {
        public function __construct(private PayloadSenderInterface $mock)
        {
        }

        public function sender(): PayloadSenderInterface
        {
            return $this->mock;
        }
    };

    $job  = ['job_id' => 'job_1', 'display_name' => 'SendInvoice'];
    $item = Capture::item(new ItemPayload('queries', ['sql' => 'select 1']));

    expect($item['job'])->toBe($job);

    $dispatcher->handle($item);

    expect($seen[0]['job'])->toBe($job)
        ->and($sent[0]['job'])->toBe($job);
});

it('records a capture without delivering it to the app', function () {
    $seen = [];
    Capture::addSink(function (array $item) use (&$seen) {
        $seen[] = $item;
    });

    $sent   = false;
    $sender = new class ($sent) implements PayloadSenderInterface {
        public function __construct(public bool &$sent)
        {
        }

        public function handle(Payload|array $payload): bool
        {
            $this->sent = true;

            return true;
        }
    };

    $dispatcher = new class ($sender) extends Dispatcher {
        public function __construct(private PayloadSenderInterface $mock)
        {
        }

        public function sender(): PayloadSenderInterface
        {
            return $this->mock;
        }
    };

    $item = Capture::item(new ItemPayload('queries', ['sql' => 'select 1']));
    $dispatcher->handle($item, deliver: false);

    expect($seen)->toBe([$item])
        ->and($sent)->toBeFalse();
});
