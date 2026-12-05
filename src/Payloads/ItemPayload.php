<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

/**
 * A typed item with its own body (contract v5: cache, gate, http, …). Adding a type takes a name and a body here
 * and one entry in the app's type registry (app/src/shared/dumpTypes.ts), which also sets the type's default screen.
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
