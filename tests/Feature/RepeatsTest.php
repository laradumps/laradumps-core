<?php

use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Dispatcher\{Curl, RepeatStore, Repeats};

beforeEach(function () {
    Curl::reset();
    Config::sendInTests(true);
});

afterEach(function () {
    Curl::reset();
    Config::sendInTests(false);
});

function repeatCurl(array $answers): Curl
{
    return new class ($answers) extends Curl {
        /** @var list<array<mixed>> */
        public array $frames = [];

        public function __construct(private array $answers)
        {
        }

        public function dispatch(string $url, string $payloadString): bool
        {
            $this->frames[]    = json_decode($payloadString, true);
            $this->unreachable = false;
            $this->answer      = (object) (array_shift($this->answers) ?? ['accepted' => 1, 'repeat' => true]);

            return true;
        }
    };
}

function logItem(string $id, string $message = 'parse_str(): Passing null', array $extra = []): array
{
    return [
        'id'    => $id,
        'type'  => 'log_application',
        'at'    => 1000,
        'trace' => 'request-' . $id,
        'src'   => ['file' => 'app/Actions/RemoveParams.php', 'line' => 11],
        'body'  => ['level' => 'warning', 'message' => $message, 'context' => ['request' => $id], 'queries' => [$id]] + $extra,
    ];
}

it('fingerprints a log by level, message and source, not by its request or context', function () {
    expect(Repeats::fingerprint(logItem('a')))->toBe(Repeats::fingerprint(logItem('b')))
        ->and(Repeats::fingerprint(logItem('a')))->not->toBe(Repeats::fingerprint(logItem('a', 'other')))
        ->and(Repeats::fingerprint(logItem('a')))->toMatch('/^[0-9a-f]{16}$/');
});

it('ignores VarDumper object and node ids in a dump fingerprint', function () {
    $dump = fn (string $html): array => ['id' => 'x', 'type' => 'dump', 'body' => ['dump' => $html], 'src' => ['file' => 'a.php', 'line' => 1]];

    expect(Repeats::fingerprint($dump('<pre id=sf-dump-111>User {#12')))->toBe(Repeats::fingerprint($dump('<pre id=sf-dump-999>User {#47')))
        ->and(Repeats::fingerprint(['id' => 'x', 'type' => 'queries', 'body' => []]))->toBeNull();
});

it('sends the full item once with its fingerprint, then only a counted repeat', function () {
    $curl = repeatCurl([['accepted' => 1, 'repeat' => true]]);

    $curl->handleMany([logItem('a')]);
    $curl->handleMany([logItem('b'), logItem('c'), logItem('d')]);

    [$first, $second] = $curl->frames;

    expect($first['items'][0]['fp'])->toBe(Repeats::fingerprint(logItem('a')))
        ->and($first['items'][0]['body']['message'])->toBe('parse_str(): Passing null')
        ->and($second['items'])->toHaveCount(1)
        ->and($second['items'][0])->toMatchArray(['type' => 'repeat', 'body' => ['fp' => $first['items'][0]['fp'], 'n' => 3]])
        ->and(strlen((string) json_encode($second['items'][0])))->toBeLessThan(120);
});

it('never shrinks for an app that does not answer repeat', function () {
    $curl = repeatCurl([['accepted' => 1], ['accepted' => 1]]);

    $curl->handleMany([logItem('a')]);
    $curl->handleMany([logItem('b')]);

    expect($curl->frames[1]['items'][0]['type'])->toBe('log')
        ->and(RepeatStore::supported())->toBeFalse();
});

it('resends the full item when the app no longer knows the fingerprint', function () {
    $fp   = Repeats::fingerprint(logItem('a'));
    $curl = repeatCurl([['accepted' => 1, 'repeat' => true], ['accepted' => 1, 'repeat' => true, 'missing' => [$fp]]]);

    $curl->handleMany([logItem('a')]);
    $curl->handleMany([logItem('b'), logItem('c')]);

    $resend = $curl->frames[2]['items'];

    expect($curl->frames)->toHaveCount(3)
        ->and($resend[0])->toMatchArray(['type' => 'log', 'fp' => $fp])
        ->and($resend[1])->toMatchArray(['type' => 'repeat', 'body' => ['fp' => $fp, 'n' => 1]]);
});

it('remembers across requests through a marker file', function () {
    $curl = repeatCurl([]);
    $curl->handleMany([logItem('a')]);

    RepeatStore::forget();

    $curl->handleMany([logItem('b')]);

    expect($curl->frames[1]['items'][0]['type'])->toBe('repeat');
});

it('sends every item in full when ui.group_repeats is off', function () {
    withTempConfig(['app' => ['in_testing' => true], 'ui' => ['group_repeats' => false]], function () {
        $curl = repeatCurl([]);
        $curl->handleMany([logItem('a')]);
        $curl->handleMany([logItem('b')]);

        expect($curl->frames[0]['items'][0])->not->toHaveKey('fp')
            ->and($curl->frames[1]['items'][0]['type'])->toBe('log');
    });
});
