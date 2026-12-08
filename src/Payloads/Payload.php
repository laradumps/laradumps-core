<?php

namespace LaraDumps\LaraDumpsCore\Payloads;

use LaraDumps\LaraDumpsCore\Actions\Config;
use LaraDumps\LaraDumpsCore\Support\Uuid;
use Spatie\Backtrace\Frame;

/**
 * One v5 item (the app reads it in src/shared/contract.ts). A payload names its type and
 * body; screen and label are optional. What is the same for every item of a project (path, workdir, wsl) travels
 * once per frame in Actions/Envelope, not here.
 */
abstract class Payload
{
    private ?string $id = null;

    private ?bool $raise = null;

    private ?Frame $frame = null;

    private array $snippet = [];

    private static ?string $trace = null;

    /** Label, color and screen chained after the dump (ds($x)->label('a')->red()), sent with it in one item. */
    private array $ui = [];

    abstract public function type(): string;

    abstract public function content(): array;

    /** Screen the app shows the item in; null leaves it to the app's type registry. */
    public function screen(): ?string
    {
        return null;
    }

    public function label(): ?string
    {
        return null;
    }

    /** @api */
    public static function startRequest(): void
    {
        self::$trace = uniqid('', true);
    }

    /** @api */
    public function setCodeSnippet(array $codeSnippet): void
    {
        $this->snippet = $codeSnippet;
    }

    public function setFrame(array|Frame $frame): void
    {
        if ($frame instanceof Frame) {
            $this->frame = $frame;

            return;
        }

        $file   = $frame['file'] ?? null;
        $line   = $frame['line'] ?? null;
        $method = $frame['function'] ?? null;
        $class  = $frame['class'] ?? null;

        $this->frame = new Frame(
            file: is_string($file) ? $file : '',
            lineNumber: is_int($line) ? $line : 0,
            arguments: null,
            method: is_string($method) ? $method : null,
            class: is_string($class) ? $class : null,
        );
    }

    public function setNotificationId(string $id): void
    {
        $this->id = $id;
    }

    public function id(): string
    {
        return $this->id ??= Uuid::v4();
    }

    public function fold(?string $label = null, ?string $color = null, ?string $screen = null, ?bool $window = null): void
    {
        $this->ui = array_filter(['label' => $label, 'color' => $color, 'screen' => $screen, 'window' => $window], fn (string|bool|null $value): bool => $value !== null) + $this->ui;
    }

    public function autoInvokeApp(?bool $enable = null): void
    {
        $this->raise = $enable;
    }

    /** @return array{id: string, type: string, at?: int, trace?: string, body: array, src?: array, ui?: array, ctx?: array, snippet?: list<mixed>} */
    public function toArray(): array
    {
        $item = [
            'id'    => $this->id(),
            'type'  => $this->type(),
            'at'    => (int) round(microtime(true) * 1000),
            'trace' => self::$trace ??= uniqid('', true),
            'body'  => $this->content(),
        ];

        if ($this->frame instanceof \Spatie\Backtrace\Frame) {
            $item['src'] = ['file' => str_replace(appBasePath() . DIRECTORY_SEPARATOR, '', $this->frame->file), 'line' => $this->frame->lineNumber];
        }

        $ui = $this->ui();

        if ($ui !== []) {
            $item['ui'] = $ui;
        }

        $ctx = $this->context();

        if ($ctx !== []) {
            $item['ctx'] = $ctx;
        }

        if ($this->snippet !== []) {
            $item['snippet'] = array_values($this->snippet);
        }

        return $item;
    }

    private function ui(): array
    {
        $raise  = $this->raise ?? boolval(Config::get('ui.raise_app'));
        $window = boolval($this->ui['window'] ?? false);

        $ui = array_filter([
            'screen' => $this->ui['screen'] ?? $this->screen() ?? $this->legacy('toScreen', 'screen()'),
            'label'  => $this->ui['label'] ?? $this->label() ?? $this->legacy('withLabel', 'label()'),
            'color'  => $this->ui['color'] ?? null,
            'raise'  => $raise ? true : null,
            'window' => $window ? true : null,
        ], fn (mixed $value): bool => $value !== null && $value !== '');

        // 'home' is the app's default screen: leave it out of the wire.
        if (($ui['screen'] ?? null) === 'home') {
            unset($ui['screen']);
        }

        return $ui;
    }

    private function legacy(string $method, string $current): ?string
    {
        if (!method_exists($this, $method)) {
            return null;
        }

        static $warned = [];

        if (!isset($warned[static::class . $method])) {
            $warned[static::class . $method] = true;
            error_log('LaraDumps: ' . get_debug_type($this) . "::{$method}() is the v4 API and is deprecated. Override {$current} and return a string.");
        }

        /** @var callable(): mixed $callable */
        $callable = [$this, $method];
        $value    = $callable();

        if (is_object($value) && !$value instanceof \Stringable) {
            $props = get_object_vars($value);
            $value = $props[array_values(array_intersect(['name', 'screenName', 'label', 'labelName', 'text'], array_keys($props)))[0] ?? ''] ?? null;
        }

        return is_string($value) || $value instanceof \Stringable ? (string) $value : null;
    }

    /** Laravel's Context of the request, unless `extra.context` is off. */
    private function context(): array
    {
        if (!class_exists(\Illuminate\Foundation\Application::class) || !class_exists(\Illuminate\Support\Facades\Context::class)) {
            return [];
        }

        // @codeCoverageIgnoreStart
        return Config::get('extra.context', true) === true ? \Illuminate\Support\Facades\Context::all() : [];
        // @codeCoverageIgnoreEnd
    }
}
