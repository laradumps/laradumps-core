<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Dispatcher;

/**
 * Contract for a remote destination of dumps (for example LaraDumps Cloud).
 *
 * Core ships no remote adapter. A package registers one with Dispatcher::useRemote(), and the
 * dispatcher then sends to the local app first and to the adapter when the app does not answer.
 */
interface RemoteAdapter extends PayloadSenderInterface
{
    /** @param list<array<mixed>> $payloads sent in one frame */
    public function handleMany(array $payloads): bool;
}
