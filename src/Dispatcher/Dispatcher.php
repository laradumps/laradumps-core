<?php

namespace LaraDumps\LaraDumpsCore\Dispatcher;

class Dispatcher
{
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

        return $this->deliver($this->sender(), $payloads);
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
        return new Curl();
    }

    /** @api */
    public static function reset(): void
    {
        Capture::reset();
    }
}
