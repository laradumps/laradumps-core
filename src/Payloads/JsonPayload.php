<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

class JsonPayload extends Payload
{
    public function __construct(
        public string $string,
        private readonly string $screen = 'home',
        private readonly string $label = '',
    ) {
    }

    public function type(): string
    {
        return 'json';
    }

    public function content(): array
    {
        return [
            'string' => $this->string,
        ];
    }

    public function screen(): ?string
    {
        return $this->screen;
    }

    public function label(): ?string
    {
        return $this->label;
    }
}
