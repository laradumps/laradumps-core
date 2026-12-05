<?php

use LaraDumps\LaraDumpsCore\Actions\{WireEncoder};
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Payloads\{DumpPayload, Payload};
use LaraDumps\LaraDumpsCore\Tests\Feature\ClassWithException;

it('should return the correct payload to dump', function () {
    $args = [
        'name' => 'Luan',
    ];

    [$args, $id] = WireEncoder::encode($args);

    $frame = [
        'file' => 'Test',
        'line' => 1,
    ];

    $laradumps = new LaraDumps();
    $payload   = new DumpPayload($args);
    $payload->setFrame($frame);

    $payload = $laradumps->send($payload, withFrame: false)->toArray();

    expect($payload)
        ->id->toBeUuid()
        ->type->toBe('dump')
        ->src->toBe(['file' => 'Test', 'line' => 1])
        ->and($payload['body']['dump'])
        ->toBe(['ld' => ['t' => 'a', 'n' => 1, 'k' => [['name', 'Luan']]]]);
});

it('code snippet work properly - between 6-6', function () {
    $class = new ClassWithException();

    $context = $class->handleCodeSnippet(6, 6);

    expect($context[0])
        ->toHaveKeys(['file', 'line', 'snippet'])
        ->and($context[0])
        ->file->toContain(adjustPathToDirectorySeparator('tests/Feature/ClassWithException.php'))
        ->line->toBe(16)
        ->and($context[0])
        ->snippet->toBe([
            10 => "    {",
            11 => "        \$this->handleCodeSnippet();",
            12 => "    }",
            13 => "",
            14 => '    public function handleCodeSnippet(int $linesAbove = 6, int $linesBelow = 6)',
            15 => "    {",
            16 => "        \$exception = new \Exception('Error!');",
            17 => "",
            18 => '        return (new CodeSnippet($linesAbove, $linesBelow))->fromException($exception);',
            19 => "    }",
            20 => "}",
        ]);
});

it('code snippet work properly - between 10-4', function () {
    $class = new ClassWithException();

    $context = $class->handleCodeSnippet(10, 4);

    expect($context[0])
        ->toHaveKeys(['file', 'line', 'snippet'])
        ->and($context[0])
        ->file->toContain(adjustPathToDirectorySeparator('tests/Feature/ClassWithException.php'))
        ->line->toBe(16)
        ->and($context[0])
        ->snippet->toBe([
            6  => '',
            7  => 'class ClassWithException',
            8  => '{',
            9  => '    public function __construct()',
            10 => '    {',
            11 => '        $this->handleCodeSnippet();',
            12 => '    }',
            13 => '',
            14 => '    public function handleCodeSnippet(int $linesAbove = 6, int $linesBelow = 6)',
            15 => '    {',
            16 => '        $exception = new \Exception(\'Error!\');',
            17 => '',
            18 => '        return (new CodeSnippet($linesAbove, $linesBelow))->fromException($exception);',
            19 => '    }',
            20 => '}',
        ]);
});

it('code snippet work properly - second Code Snippet file contents', function () {
    $class = new ClassWithException();

    $context = $class->handleCodeSnippet(10, 4);

    expect($context[1])
        ->toHaveKeys(['file', 'line', 'snippet'])
        ->and($context[1])
        ->file->toContain(adjustPathToDirectorySeparator('tests/Feature/PayloadTest.php'))
        ->line->toBe(93)
        ->and($context[1])
        ->snippet->toHaveCount(15);
});

it('setCodeSnippet stores and includes snippet in toArray', function () {
    $laradumps = new LaraDumps();
    $payload   = new DumpPayload('test');
    $payload->setFrame(['file' => 'Test.php', 'line' => 1]);

    $snippet = [
        ['file' => 'Test.php', 'line' => 10, 'snippet' => [9 => 'line 9', 10 => 'line 10', 11 => 'line 11']],
    ];
    $payload->setCodeSnippet($snippet);
    $payload->setNotificationId('test-id');

    $array = $payload->toArray();
    expect($array['snippet'])->toBe($snippet);
});

it('sends no ctx when Laravel is not available', function () {
    $payload = new DumpPayload('test');
    $payload->setFrame(['file' => 'Test.php', 'line' => 1]);
    $payload->setNotificationId('test-id');

    $array = $payload->toArray();
    expect($array)->not->toHaveKey('ctx');
});

it('gives each request started in a long-lived worker its own trace', function () {
    $send = fn () => (new LaraDumps())->send(new DumpPayload('x'), withFrame: false)->toArray();

    Payload::startRequest();

    $first = $send();
    expect($send()['trace'])->toBe($first['trace'])
        ->and($first['at'])->toBeInt();

    Payload::startRequest();
    expect($send()['trace'])->not->toBe($first['trace']);
});

it('honors the v4 toScreen() and withLabel() of a custom payload', function () {
    $payload = new class () extends Payload {
        public function type(): string
        {
            return 'custom';
        }

        public function content(): array
        {
            return [];
        }

        public function toScreen(): object
        {
            return new class () {
                public string $screenName = 'billing';
            };
        }

        public function withLabel(): string
        {
            return 'Invoice';
        }
    };

    $previous = ini_set('error_log', (string) ($log = tempnam(sys_get_temp_dir(), 'ld')));

    try {
        $ui = $payload->toArray()['ui'];
    } finally {
        ini_set('error_log', (string) $previous);
    }

    expect($ui)->toMatchArray(['screen' => 'billing', 'label' => 'Invoice'])
        ->and(substr_count((string) file_get_contents($log), 'v4 API'))->toBe(2);

    unlink($log);
});
