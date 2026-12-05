<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

class ValidJsonPayload extends Payload
{
    public function type(): string
    {
        return 'json_validate';
    }

    public function content(): array
    {
        return [];
    }
}
