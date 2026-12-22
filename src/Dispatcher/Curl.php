<?php

namespace LaraDumps\LaraDumpsCore\Dispatcher;

use LaraDumps\LaraDumpsCore\Actions\{Config, Envelope};
use LaraDumps\LaraDumpsCore\Payloads\Payload;

class Curl implements PayloadSenderInterface
{
    private const string DEFAULT_HOST    = '127.0.0.1';
    private const string DEFAULT_PORT    = '9191';
    private const string RESOURCE        = '/v5/ingest';
    private const int TIMEOUT            = 1;
    private const int CONNECT_TIMEOUT_MS = 100;

    /** After no host answered, skip sending for this long so a closed app never costs a timeout per dump. */
    private const int RETRY_SECONDS = 5;

    public const DEFAULT_TOKEN = '123456';

    private static bool $ignorePrimary = false;

    private static int $downUntil = 0;

    /** The app answered 404 on /v5/ingest: it predates contract v5 and is told once per contract version, across requests. */
    private static bool $outdatedApp = false;

    /** Whether the last dispatch got a 404, the answer of an app without /v5/ingest. */
    protected bool $notFound = false;

    /** Whether the last dispatch failed at the transport level (refused, timeout, DNS), not on the answer. */
    protected bool $unreachable = false;

    protected ?object $answer = null;

    private ?string $primaryUrl = null;

    private ?string $secondaryUrl = null;

    /** @api */
    public static function make(): self
    {
        return new self();
    }

    public function handle(array|Payload $payload): bool
    {
        return $this->handleMany([$payload instanceof Payload ? $payload->toArray() : $payload]);
    }

    /**
     * One v5 frame for all payloads.
     *
     * @param list<array<mixed>> $payloads
     */
    public function handleMany(array $payloads): bool
    {
        if (self::$downUntil > time() || $payloads === [] || Config::offInTests()) {
            return false;
        }

        $frame = Repeats::shrink($payloads);

        if (!$this->send($frame['items'])) {
            return false;
        }

        $resend = Repeats::answer($this->answer, $frame['pending']);

        return $resend === [] || $this->send($resend);
    }

    /** @param list<array<mixed>> $items */
    private function send(array $items): bool
    {
        $json = json_encode(Envelope::frame($items), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return is_string($json) && $this->post($json);
    }

    private function post(string $json): bool
    {
        $primaryUnreachable = true;

        if (!self::$ignorePrimary) {
            if ($this->dispatch($this->getPrimaryUrl(), $json)) {
                return true;
            }

            $primaryUnreachable = $this->unreachable;
            $this->warnOutdatedApp();
        }

        if (FallbackHost::usable(Config::get('app.fallback_host'), $this->osFamily()) && $this->dispatch($this->getSecondaryUrl(), $json)) {
            self::$ignorePrimary = true;

            return true;
        }

        $this->warnOutdatedApp();

        if ($primaryUnreachable && $this->unreachable) {
            self::$downUntil = time() + self::RETRY_SECONDS;
        }

        return false;
    }

    /**
     * Whether the app still holds a `ds()->pause()` lock: true while paused, false once the user pressed Continue,
     * the lock timed out or the app does not know it, null when the app could not be asked.
     */
    public function lockActive(string $lock): ?bool
    {
        if (preg_match('/^[A-Za-z0-9-]{8,64}$/', $lock) !== 1) {
            return false;
        }

        $base = self::$ignorePrimary ? $this->getSecondaryUrl() : $this->getPrimaryUrl();
        $url  = substr($base, 0, -strlen(self::RESOURCE)) . '/v5/locks/' . $lock;

        $answer = $this->fetch($url);

        if ($answer === null) {
            return null;
        }

        return ($answer['active'] ?? false) === true;
    }

    /**
     * GET for the lock endpoint. Returns the decoded answer, [] for a 404 (an app without locks, or a lock it
     * does not hold), or null when the request failed.
     *
     * @param  non-empty-string  $url
     * @return null|array<mixed>
     */
    protected function fetch(string $url): ?array
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL               => $url,
            CURLOPT_HTTPGET           => true,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_HTTPHEADER        => $this->headers(),
            CURLOPT_TIMEOUT           => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT_MS => self::CONNECT_TIMEOUT_MS,
            CURLOPT_PROXY             => '',
        ]);

        /** @var string|false $response */
        $response = curl_exec($ch);
        $status   = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($response === false || curl_errno($ch) !== 0) {
            return null;
        }

        if ($status === 404) {
            return [];
        }

        $decoded = json_decode($response, true);

        return $status === 200 && is_array($decoded) ? $decoded : null;
    }

    /** @api */
    public static function reset(): void
    {
        self::$ignorePrimary = false;
        self::$downUntil     = 0;
        self::$outdatedApp   = false;
        RepeatStore::reset();

        if (is_file(self::outdatedFlag())) {
            unlink(self::outdatedFlag());
        }
    }

    private static function outdatedFlag(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'laradumps-outdated-app-v' . Envelope::VERSION;
    }

    private function warnOutdatedApp(): void
    {
        if (self::$outdatedApp || !$this->notFound) {
            return;
        }

        self::$outdatedApp = true;

        if (is_file(self::outdatedFlag())) {
            return;
        }

        @touch(self::outdatedFlag());
        error_log('LaraDumps: the desktop app is older than this package (no /v5/ingest). Update the app to see dumps.');
    }

    /** @param non-empty-string $url */
    public function dispatch(string $url, string $payloadString): bool
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL               => $url,
            CURLOPT_POST              => true,
            CURLOPT_POSTFIELDS        => $payloadString,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_HTTPHEADER        => $this->headers(),
            CURLOPT_TIMEOUT           => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT_MS => self::CONNECT_TIMEOUT_MS,
            CURLOPT_PROXY             => '',
        ]);

        /** @var string|false $response */
        $response = curl_exec($ch);

        $this->unreachable = curl_errno($ch) !== 0;
        $this->notFound    = curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 404;
        $this->answer      = null;

        if ($response === false || $response === '') {
            return false;
        }

        $result = json_decode($response);

        if (!$result instanceof \stdClass) {
            return false;
        }

        $this->answer = $result;

        // `accepted` also comes on a 422: the app is up, only that item was rejected.
        return isset($result->accepted);
    }

    /**
     * The app asks for its token from anything that is not a local page on its own machine (Docker, VM, another host).
     *
     * @return list<string>
     */
    protected function headers(): array
    {
        $token = Config::get('app.token');

        $token = is_string($token) || is_int($token) ? (string) $token : '';

        return ['Content-Type: application/json', 'X-LaraDumps-Token: ' . ($token !== '' ? $token : self::DEFAULT_TOKEN)];
    }

    protected function osFamily(): string
    {
        return PHP_OS_FAMILY;
    }

    /** @return non-empty-string */
    private function getPrimaryUrl(): string
    {
        if ($this->primaryUrl !== null) {
            return $this->primaryUrl . self::RESOURCE;
        }

        $host = Config::get('app.host', self::DEFAULT_HOST);
        $port = Config::get('app.port', self::DEFAULT_PORT);

        $this->primaryUrl = (is_string($host) ? $host : self::DEFAULT_HOST) . ':' . (is_string($port) || is_int($port) ? (string) $port : self::DEFAULT_PORT);

        return $this->primaryUrl . self::RESOURCE;
    }

    /** @return non-empty-string */
    private function getSecondaryUrl(): string
    {
        if ($this->secondaryUrl !== null) {
            return $this->secondaryUrl . self::RESOURCE;
        }

        $host = Config::get('app.fallback_host');
        $port = Config::get('app.port');

        $this->secondaryUrl = (is_string($host) ? $host : '') . ':' . (is_string($port) || is_int($port) ? (string) $port : '');

        return $this->secondaryUrl . self::RESOURCE;
    }
}
