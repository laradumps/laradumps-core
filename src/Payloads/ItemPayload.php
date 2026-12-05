<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

/**
 * A typed item with its own body (contract v5: cache, gate, http, …).
 *
 * @api
 */
final class ItemPayload extends Payload
{
    public function __construct(
        private readonly string $type,
        private readonly array $body,
        private readonly string $label = '',
    ) {
    }

    public function type(): string
    {
        return $this->type;
    }

    public function content(): array
    {
        return $this->body;
    }

    public function label(): string
    {
        return $this->label;
    }
}
