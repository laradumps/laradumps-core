<?php

use LaraDumps\LaraDumpsCore\Dispatcher\Curl;
use LaraDumps\LaraDumpsCore\LaraDumps;
use LaraDumps\LaraDumpsCore\Payloads\Payload;

function callersIn(array $files, string $entry = 'index.php', string $cwd = '.', array $vars = []): array
{
    $app  = realpath(sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'acme-shop-' . bin2hex(random_bytes(4));
    $path = fn (string $file): string => $app . DIRECTORY_SEPARATOR . adjustPathToDirectorySeparator($file);

    foreach ($files as $file => $code) {
        @mkdir(dirname($path($file)), recursive: true);
        file_put_contents($path($file), $code);
    }

    $sent = [];
    $back = getcwd();
    LaraDumps::beforeSend(function (Payload $payload) use (&$sent): void {
        $sent[] = $payload->toArray();
    });
    chdir($path($cwd));

    try {
        (static function (string $entry) use ($vars, &$sent): void {
            extract($vars);

            require $entry;
        })($path($entry));
    } finally {
        chdir($back);
        LaraDumps::beforeSend(null);

        $tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($tree as $node) {
            $node->isDir() ? rmdir($node->getPathname()) : unlink($node->getPathname());
        }
        rmdir($app);
    }

    return array_map(
        fn (array $item): string => str_replace([$app . DIRECTORY_SEPARATOR, '\\'], ['', '/'], $item['src']['file']) . ':' . $item['src']['line'],
        $sent,
    );
}

it('shows the file and line that called ds()', function (array $files, string $caller) {
    expect(callersIn($files))->toBe([$caller]);
})->with([
    'in an app file' => [
        ['index.php' => <<<'APP'
            <?php

            ds('order');
            APP],
        'index.php:3',
    ],
    'in a static method' => [
        [
            'index.php' => <<<'APP'
                <?php

                require 'app/CallerStaticReport.php';
                CallerStaticReport::run();
                APP,
            'app/CallerStaticReport.php' => <<<'APP'
                <?php

                class CallerStaticReport
                {
                    public static function run(): void
                    {
                        ds('order');
                    }
                }
                APP,
        ],
        'app/CallerStaticReport.php:7',
    ],
    'in an instance method' => [
        [
            'index.php' => <<<'APP'
                <?php

                require 'app/CallerReport.php';
                (new CallerReport())->run();
                APP,
            'app/CallerReport.php' => <<<'APP'
                <?php

                class CallerReport
                {
                    public function run(): void
                    {
                        $total = 10;

                        ds($total);
                    }
                }
                APP,
        ],
        'app/CallerReport.php:9',
    ],
    'in a closure' => [
        [
            'index.php' => <<<'APP'
                <?php

                $report = require 'app/report.php';
                $report();
                APP,
            'app/report.php' => <<<'APP'
                <?php

                return function (): void {
                    ds('order');
                };
                APP,
        ],
        'app/report.php:4',
    ],
]);

it('shows the first app line when the ds() is in a vendor file', function () {
    $files = [
        'index.php' => <<<'APP'
            <?php

            require 'vendor/acme/cart/helpers.php';

            caller_cart_total();
            APP,
        'vendor/acme/cart/helpers.php' => <<<'APP'
            <?php

            function caller_cart_total(): void
            {
                ds('from vendor');
            }
            APP,
    ];

    expect(callersIn($files))->toBe(['index.php:5']);
});

it('skips an internal PHP function between the app and vendor', function (string $call) {
    $files = [
        'index.php' => <<<APP
            <?php

            \$dump = require 'vendor/acme/cart/items.php';

            {$call}
            APP,
        'vendor/acme/cart/items.php' => <<<'APP'
            <?php

            return static function (): void {
                ds('from vendor');
            };
            APP,
    ];

    expect(callersIn($files))->toBe(['index.php:5']);
})->with([
    'array_map'  => ["array_map(\$dump, ['KB-01']);"],
    'array_walk' => ["\$items = ['KB-01']; array_walk(\$items, \$dump);"],
]);

it('leaves vendor out too when the app runs from public/', function () {
    $files = [
        'public/index.php' => <<<'APP'
            <?php

            require __DIR__ . '/../app/checkout.php';
            APP,
        'app/checkout.php' => <<<'APP'
            <?php

            require __DIR__ . '/../vendor/acme/cart/shipping.php';

            caller_cart_shipping();
            APP,
        'vendor/acme/cart/shipping.php' => <<<'APP'
            <?php

            function caller_cart_shipping(): void
            {
                ds('from vendor');
            }
            APP,
    ];

    expect(callersIn($files, 'public/index.php', 'public'))->toBe(['app/checkout.php:5']);
});

it('shows the file and line that called pause()', function () {
    $curl = new class () extends Curl {
        public array $sent = [];

        public function handle(array|Payload $payload): bool
        {
            $this->sent[] = $payload;

            return false;
        }
    };
    $ld = new class ($curl) extends LaraDumps {
        public function __construct(private Curl $curl)
        {
            parent::__construct();
        }

        protected function pauseSender(): Curl
        {
            return $this->curl;
        }
    };

    $callers = callersIn(['index.php' => <<<'APP'
        <?php

        $ld->pause(1);
        $sent = $curl->sent;
        APP], vars: ['ld' => $ld, 'curl' => $curl]);

    expect($callers)->toBe(['index.php:3']);
});
