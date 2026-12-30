<?php

namespace LaraDumps\LaraDumpsCore;

use Closure;
use LaraDumps\LaraDumpsCore\Actions\{Config, Support, VariableParser, WireEncoder};
use LaraDumps\LaraDumpsCore\Dispatcher\{Buffer, Capture, Curl, Dispatcher, Pause};
use LaraDumps\LaraDumpsCore\Payloads\{
    BenchmarkPayload,
    ClearPayload,
    DumpPayload,
    GroupedDumpPayload,
    ItemPayload,
    JsonPayload,
    PatchPayload,
    Payload,
    TablePayload,
    TimeTrackPayload,
    ValidJsonPayload,
    ValidateStringPayload
};
use LaraDumps\LaraDumpsCore\Support\{CodeSnippet, Uuid};
use Spatie\Backtrace\{Backtrace, Frame};

/** @api */
class LaraDumps
{
    private array $backtraceExcludePaths = [
        '/vendor/laravel/framework/src/Illuminate/Support/Traits',
        '/vendor/laravel/framework/src/Illuminate/Events',
        '/vendor/laravel/framework/src/Illuminate/Database',
        '/artisan',
        '/packages/laradumps',
        '/packages/laradumps-core',
        '/laradumps/laradumps/',
        '/laradumps/laradumps-core/',
    ];

    public static ?\Closure $beforeSend = null;

    private static bool $launched = false;

    private ?string $pendingVariableName = null;

    private array $passValues = [];

    /** The last dump, held until the chain ends so label/color/screen travel with it instead of as extra requests. */
    private ?Payload $pending = null;

    private const array FOLDABLE = ['dump', 'json', 'dump_group', 'model', 'trace'];

    private const int TRACE_LIMIT = 200;

    public function __construct(
        private string $notificationId = '',
    ) {
        Config::selfHeal();

        /** @var int $sleep */
        $sleep = Config::get('ui.sleep', 0);

        if ($sleep > 0) {
            sleep($sleep);
        }

        $this->notificationId = Uuid::v4();
    }

    protected function beforeWrite(mixed $args): \Closure
    {
        $variableName              = $this->pendingVariableName;
        $this->pendingVariableName = null;

        return function () use ($args, $variableName): array {
            if (is_string($args) && Support::isJson($args)) {
                return [
                    new JsonPayload($args, variableName: $variableName),
                    uniqid(),
                ];
            }

            [$pre, $id] = WireEncoder::encode($args);

            return [
                new DumpPayload($pre, variableType: gettype($args), variableName: $variableName),
                $id,
            ];
        };
    }

    public function send(Payload $payload, bool $withFrame = true, bool $queue = false): Payload
    {
        $this->flush();

        LaraDumps::macosAutoLaunch();

        if ($withFrame) {
            $this->attachFrame($payload);
        }

        $payload->setNotificationId($this->notificationId);

        if (($closure = static::$beforeSend) instanceof \Closure) {
            $closure($payload, $withFrame);
        }

        if (in_array($payload->type(), self::FOLDABLE, true)) {
            $this->pending = $payload;

            return $payload;
        }

        if ($queue) {
            Buffer::push($this->item($payload));

            return $payload;
        }

        $this->dispatchPayload($payload);

        return $payload;
    }

    private function attachFrame(Payload $payload): void
    {
        $backtrace = Backtrace::create();
        $backtrace = $backtrace->applicationPath(appBasePath());
        $frame     = $this->parseFrame($backtrace);

        if ($frame instanceof Frame) {
            $payload->setFrame($frame);
        }
    }

    /**
     * Stops here until you press Continue on the card in the desktop app, or until `$timeout` seconds pass.
     * Goes on at once when the app is closed or does not answer, and never pauses in tests. Only the app on this
     * machine can pause.
     *
     * @api
     */
    public function pause(int $timeout = Pause::DEFAULT_TIMEOUT): self
    {
        $this->flush();
        Buffer::flush();

        $sender = $this->pauseSender();

        if (!$sender instanceof Curl) {
            return $this;
        }

        LaraDumps::macosAutoLaunch();

        $timeout = Pause::timeout($timeout);
        $lock    = Uuid::v4();
        $payload = new ItemPayload('pause', ['lock' => $lock, 'timeout' => $timeout]);

        $this->attachFrame($payload);
        $payload->setNotificationId($this->notificationId);

        if ($sender->handle($this->item($payload))) {
            Pause::wait($sender, $lock, $timeout);
        }

        return $this;
    }

    /**
     * Shows the calls that led to this line: under the dump it is chained to, or on a card of its own.
     *
     * @api
     */
    public function trace(): self
    {
        $calls = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::TRACE_LIMIT);

        if (!$this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            $this->notificationId = Uuid::v4();
            $this->send(new ItemPayload('trace', []));
        }

        $this->pending?->setCodeSnippet((new CodeSnippet(appOnly: true))->fromDebugBacktrace($calls));

        return $this;
    }

    /** The local app, or null in tests; overridden by the tests of pause() itself. */
    protected function pauseSender(): ?Curl
    {
        return runningInTest() ? null : Curl::make();
    }

    /** Sends the held dump. Runs when the chain ends (destructor), before the next send, and before die(). */
    public function flush(): void
    {
        if (!$this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            return;
        }

        $payload       = $this->pending;
        $this->pending = null;

        $this->dispatchPayload($payload);
    }

    public function __destruct()
    {
        try {
            $this->flush();
        } catch (\Throwable) {
            // A dump never breaks the app, also at the end of the chain.
        }
    }

    protected function dispatchPayload(Payload $payload): void
    {
        // Held observer payloads go first, so the app shows them before this dump, in the order they happened.
        Buffer::flush();
        (new Dispatcher())->handle($this->item($payload));
    }

    protected function item(Payload $payload): array
    {
        return Capture::item($payload);
    }

    public function writeGrouped(array $args, string $file, int $line): self
    {
        $varInfos = VariableParser::parse($file, $line, count($args));
        $items    = [];

        foreach ($args as $i => $arg) {
            [$tree] = WireEncoder::encode($arg, forceCloner: true);

            $items[] = [
                'name'          => $varInfos[$i]['name'] ?? 'arg' . $i,
                'line'          => $varInfos[$i]['line'] ?? $line,
                'dump'          => $tree,
                'variable_type' => gettype($arg),
            ];
        }

        $payload = new GroupedDumpPayload($items);
        $this->send($payload);

        return $this;
    }

    public function write(mixed $args = null, ?bool $autoInvokeApp = null, ?string $variableName = null): self
    {
        $this->pendingVariableName = $variableName;
        [$payload]                 = $this->beforeWrite($args)();

        /** @var Payload $payload */
        $payload->autoInvokeApp($autoInvokeApp);

        $this->send($payload);

        return $this;
    }

    public function setPassValues(array $values): self
    {
        $this->passValues = $values;

        return $this;
    }

    /** @api */
    public function pass(): mixed
    {
        return count($this->passValues) > 1 ? $this->passValues : ($this->passValues[0] ?? null);
    }

    /**
     * Send custom color
     */
    public function color(string $color): LaraDumps
    {
        if ($this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            $this->pending->fold(color: $color);

            return $this;
        }

        $this->send(new PatchPayload(['color' => $color]), withFrame: false);

        return $this;
    }

    /** @api */
    public function s(string $screen): LaraDumps
    {
        return $this->toScreen($screen);
    }

    /** @api */
    public function w(string $screen): LaraDumps
    {
        return $this->toScreenWindow($screen);
    }

    /**
     * Add new screen
     */
    public function toScreen(string $screenName): LaraDumps
    {
        if ($this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            $this->pending->fold(screen: $screenName);

            return $this;
        }

        $this->send(new PatchPayload(['screen' => $screenName]), withFrame: false);

        return $this;
    }

    /**
     * Add new screen window
     */
    public function toScreenWindow(
        string $screenName
    ): LaraDumps {
        if ($this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            $this->pending->fold(screen: $screenName, window: true);

            return $this;
        }

        $this->send(new PatchPayload(['screen' => $screenName, 'window' => true]), withFrame: false);

        return $this;
    }

    /**
     * Send custom label
     */
    public function label(string $label): LaraDumps
    {
        if ($this->pending instanceof \LaraDumps\LaraDumpsCore\Payloads\Payload) {
            $this->pending->fold(label: $label);

            return $this;
        }

        $this->send(new PatchPayload(['label' => $label]), withFrame: false);

        return $this;
    }

    public function origin(string $file, int $line): LaraDumps
    {
        $this->pending?->setFrame(['file' => $file, 'line' => $line]);

        return $this;
    }

    /**
     * @api
     *
     * @codeCoverageIgnore
     */
    public function die(string $status = ''): void
    {
        $this->flush();

        exit($status);
    }

    /** @api */
    public function clear(): LaraDumps
    {
        $this->send(new ClearPayload());

        return $this;
    }

    /**
     * Show the pending JSON string as plain text instead of in the app's JSON viewer.
     * Chain it before isJson() and contains(), which send the dump.
     *
     * @api
     */
    public function raw(): self
    {
        if ($this->pending instanceof JsonPayload) {
            $this->pending->raw = true;
        }

        return $this;
    }

    /** @api */
    public function isJson(): LaraDumps
    {
        $payload = new ValidJsonPayload();

        $this->send($payload);

        return $this;
    }

    /** @api */
    public function contains(string $content, bool $caseSensitive = false, bool $wholeWord = false): LaraDumps
    {
        $payload = new ValidateStringPayload('contains');
        $payload->setContent($content)
            ->setCaseSensitive($caseSensitive)
            ->setWholeWord($wholeWord)
            ->setFrame(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]);

        $this->send($payload);

        return $this;
    }

    /**
     * Send PHPInfo
     */
    public function phpinfo(): LaraDumps
    {
        $this->send(TablePayload::pairs([
            'PHP version'          => phpversion(),
            'Memory limit'         => ini_get('memory_limit'),
            'Max file upload size' => ini_get('max_file_uploads'),
            'Max post size'        => ini_get('post_max_size'),
            'ini file'             => php_ini_loaded_file(),
            'Extensions'           => implode(', ', get_loaded_extensions()),
        ], 'PHPINFO'));

        return $this;
    }

    /** @api */
    public function table(iterable|object $data = [], string $name = ''): LaraDumps
    {
        $payload = new TablePayload($data, $name);

        $this->send($payload);

        return $this;
    }

    /** @api */
    public function time(string $reference): void
    {
        $payload = new TimeTrackPayload($reference);

        $this->send($payload);
    }

    /** @api */
    public function stopTime(string $reference): void
    {
        $payload = new TimeTrackPayload($reference, true);
        $payload->setFrame(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]);

        $this->send($payload);
    }

    /** @api */
    public function benchmark(mixed ...$args): self
    {
        $benchmarkPayload = new BenchmarkPayload($args);
        $this->send($benchmarkPayload);

        return $this;
    }

    public function parseFrame(Backtrace $backtrace): Frame|array
    {
        $ownSources = array_values(array_unique([
            str_replace('\\', '/', __DIR__) . '/',
            str_replace('\\', '/', dirname((string) (new \ReflectionClass(static::class))->getFileName())) . '/',
        ]));

        foreach ($backtrace->frames() as $frame) {
            if ($this->isApplicationFrame($frame, $ownSources)) {
                return $frame;
            }
        }

        return [];
    }

    /** @param list<string> $ownSources */
    private function isApplicationFrame(Frame $frame, array $ownSources): bool
    {
        if (!$frame->applicationFrame) {
            return false;
        }

        $normalizedPath = str_replace('\\', '/', $frame->file);

        foreach ($ownSources as $source) {
            if (str_starts_with($normalizedPath, $source)) {
                return false;
            }
        }

        foreach ($this->backtraceExcludePaths as $excludedPath) {
            if (str_contains($normalizedPath, $excludedPath)) {
                return false;
            }
        }

        return true;
    }

    /** @api */
    public static function beforeSend(?Closure $closure = null): void
    {
        static::$beforeSend = $closure;
    }

    public function danger(): LaraDumps
    {
        return $this->colorOrScreen('danger', 'red');
    }

    public function dark(): LaraDumps
    {
        return $this->color('black');
    }

    public function warning(): LaraDumps
    {
        return $this->colorOrScreen('warning', 'orange');
    }

    public function success(): LaraDumps
    {
        return $this->colorOrScreen('success', 'green');
    }

    public function info(): LaraDumps
    {
        return $this->colorOrScreen('info', 'blue');
    }

    public function red(): LaraDumps
    {
        return $this->danger();
    }

    public function blue(): LaraDumps
    {
        return $this->info();
    }

    public function green(): LaraDumps
    {
        return $this->success();
    }

    public function orange(): LaraDumps
    {
        return $this->warning();
    }

    public function black(): LaraDumps
    {
        return $this->dark();
    }

    private function colorOrScreen(string $screen, string $color): LaraDumps
    {
        if (boolval(Config::get('ui.color_in_screen'))) {
            return $this->toScreen($screen);
        }

        return $this->color($color);
    }

    public static function macosAutoLaunch(): void
    {
        if (PHP_OS_FAMILY !== 'Darwin' || !boolval(Config::get('ui.auto_launch', false))) {
            return;
        }

        if (self::$launched) {
            return;
        }

        self::$launched = true;

        $script = '
            tell application "System Events"
                if not (exists (processes whose bundle identifier is "com.laradumps.app")) then
                    tell application "LaraDumps" to activate
                    delay 1
                end if
            end tell
        ';

        static::runLauncher('osascript -e ' . escapeshellarg($script));
    }

    protected static function runLauncher(string $command): void
    {
        shell_exec($command);
    }
}
