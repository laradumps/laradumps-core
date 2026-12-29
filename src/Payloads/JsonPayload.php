<?php

declare(strict_types = 1);

namespace LaraDumps\LaraDumpsCore\Payloads;

class JsonPayload extends Payload
{
    public bool $prettyPrint = true;

    public function __construct(
        public string $string,
        private readonly string $screen = 'home',
        private readonly string $label = '',
        private readonly ?string $variableName = null,
    ) {
    }

    public function type(): string
    {
        return $this->prettyPrint ? 'json' : 'dump';
    }

    public function content(): array
    {
        if (!$this->prettyPrint) {
            return (new DumpPayload($this->string, variableType: 'string', variableName: $this->variableName))->content();
        }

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
