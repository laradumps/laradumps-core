<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

class DumpPayload extends Payload
{
    public function __construct(
        public mixed $dump,
        public ?string $variableType = null,
        private readonly string $screen = 'home',
        private readonly string $label = '',
        public ?string $variableName = null,
    ) {
    }

    public function type(): string
    {
        return 'dump';
    }

    public function content(): array
    {
        return [
            'dump'          => $this->dump,
            'variable_type' => $this->variableType,
            'variable_name' => $this->variableName,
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
