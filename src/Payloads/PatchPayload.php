<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

/** Changes label, color or screen of an item already sent (ds($x); ...; ds()->label('a')). */
final class PatchPayload extends Payload
{
    /** @param array{label?: string, color?: string, screen?: string, window?: bool} $set */
    public function __construct(public readonly array $set)
    {
    }

    public function type(): string
    {
        return 'patch';
    }

    public function content(): array
    {
        return ['ref' => $this->id(), 'set' => $this->set];
    }

    public function toArray(): array
    {
        return ['id' => $this->id() . ':' . implode(',', array_keys($this->set)), 'type' => 'patch', 'body' => $this->content()];
    }
}
