<?php

namespace LaraDumps\LaraDumpsCore\Dispatcher;

use Closure;
use LaraDumps\LaraDumpsCore\Actions\Config;

class Dispatcher
{
    private const int LOCAL_RETRY_SECONDS = 30;

    /** Until when the local app is skipped after it failed to answer. */
    private static int $localDownUntil = 0;

    /** @var (Closure(): ?RemoteAdapter)|null */
    private static ?Closure $remote = null;

    /**
     * Registers the remote adapter. The factory runs on each dispatch and returns null while the
     * remote is not configured, so dumps keep going to the local app only.
     *
     * @api
     *
     * @param (Closure(): ?RemoteAdapter)|null $factory
     */
    public static function useRemote(?Closure $factory): void
    {
        self::$remote = $factory;
    }

    public function handle(array $payload, bool $deliver = true, bool $capture = true): bool
    {
        return $this->handleMany([$payload], $deliver, $capture);
    }

    /** @param list<array<mixed>> $payloads sent in one frame */
    public function handleMany(array $payloads, bool $deliver = true, bool $capture = true): bool
    {
        if ($capture) {
            foreach ($payloads as $payload) {
                Capture::record($payload);
            }
        }

        if (!$deliver) {
            return true;
        }

        $sender = $this->sender();

        if (!$sender instanceof RemoteAdapter) {
            return $this->deliver($sender, $payloads);
        }

        return $this->deliverWithRemoteFallback($sender, $payloads);
    }

    /** @param list<array<mixed>> $payloads */
    private function deliverWithRemoteFallback(RemoteAdapter $sender, array $payloads): bool
    {
        if (self::$localDownUntil <= time()) {
            if ($this->deliver($this->local(), $payloads)) {
                return true;
            }

            if (!Config::offInTests()) {
                self::$localDownUntil = time() + self::LOCAL_RETRY_SECONDS;
            }
        }

        return $this->deliver($sender, $payloads);
    }

    /** @param list<array<mixed>> $payloads */
    private function deliver(PayloadSenderInterface $sender, array $payloads): bool
    {
        if (method_exists($sender, 'handleMany')) {
            return (bool) $sender->handleMany($payloads);
        }

        $sent = true;

        foreach ($payloads as $payload) {
            $sent = $sender->handle($payload) && $sent;
        }

        return $sent;
    }

    public function sender(): PayloadSenderInterface
    {
        $remote = self::$remote instanceof Closure ? (self::$remote)() : null;

        return $remote ?? new Curl();
    }

    /** @api */
    public static function reset(): void
    {
        self::$localDownUntil = 0;
        Capture::reset();
    }

    protected function local(): PayloadSenderInterface
    {
        return new Curl();
    }
}
