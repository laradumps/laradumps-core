<?php

use LaraDumps\LaraDumpsCore\Support\Frame;

final class FrameProbe
{
    public static int $line = __LINE__ + 4;

    public static function frames(): array
    {
        return Frame::ofApp();
    }
}

it('pairs each line of the app with the function that holds it', function () {
    [$probe, $test] = FrameProbe::frames();
    $line           = __LINE__ - 1;

    expect($probe)
        ->file->toBe(__FILE__)
        ->line->toBe(FrameProbe::$line)
        ->class->toBe(FrameProbe::class)
        ->function->toBe('frames')
        ->and($test)
        ->file->toBe(__FILE__)
        ->line->toBe($line)
        ->function->toContain('{closure');
});

it('leaves out the calls that PHP makes by itself', function () {
    [$frames] = array_map(fn (): array => Frame::ofApp(), [1]);

    expect(array_column($frames, 'line'))->not->toContain(0)
        ->and($frames[0]->line)->toBe(__LINE__ - 3)
        ->and($frames[1]->line)->toBe(__LINE__ - 4);
});

it('knows which files belong to the app', function (string $file, bool $belongs, string $separator) {
    $temp = realpath(sys_get_temp_dir());
    $app  = $temp . DIRECTORY_SEPARATOR . 'acme-shop-' . bin2hex(random_bytes(4)) . $separator;
    $path = $app . str_replace('/', $separator, $file);
    is_dir(dirname($path)) || mkdir(dirname($path), recursive: true);
    file_put_contents($path, '<?php return ' . Frame::class . '::ofApp($app);');

    $files = array_column(require $path, 'file');
    unlink($path);

    for ($dir = dirname($path); $dir !== $temp; $dir = dirname($dir)) {
        rmdir($dir);
    }

    expect(in_array($path, $files, true))->toBe($belongs)
        ->and($files)->toContain(__FILE__);
})->with([
    ['app/Order.php', true],
    ['vendor/helpers.php', false],
    ['artisan', false],
    ['please', false],
])->with(['this system' => DIRECTORY_SEPARATOR, 'Windows' => '\\']);
