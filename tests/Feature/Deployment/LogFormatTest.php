<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;
use Tests\Fixtures\Deployment\ImageFiles;

/*
 * The image writes its log to standard error as JSON lines, and one setting
 * gives plain lines back. Each case boots the application in its own process,
 * with the image's settings, and reads the line it writes.
 */

/**
 * Writes one error line to the stderr channel in a fresh process and returns what it wrote.
 *
 * @param  array<string, string>  $environment
 */
function stderrLogLine(array $environment, string $call = 'error("Disk {name} is full", ["name" => "media", "code" => 7])'): string
{
    $script = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); Illuminate\Support\Facades\Log::channel("stderr")->'.$call.';';
    $process = new Process([PHP_BINARY, '-r', $script], base_path(), [...$environment, 'APP_ENV' => 'testing', 'LOG_CHANNEL' => 'stderr', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    $process->mustRun();

    return trim($process->getErrorOutput());
}

it('sets the stderr channel to JSON lines in the image', function (): void {
    expect(ImageFiles::runtimeEnvironment()['LOG_STDERR_FORMATTER'])->toBe('Monolog\\Formatter\\JsonFormatter');
});

it('writes a line from the image’s settings as valid JSON with its level, message, context and time', function (): void {
    $line = stderrLogLine(['LOG_STDERR_FORMATTER' => ImageFiles::runtimeEnvironment()['LOG_STDERR_FORMATTER']]);
    $decoded = json_decode($line, true, flags: JSON_THROW_ON_ERROR);

    expect($decoded)->toMatchArray(['level_name' => 'ERROR', 'level' => 400, 'message' => 'Disk media is full'])
        ->and($decoded['context'])->toBe(['name' => 'media', 'code' => 7])
        ->and($decoded['datetime'])->toMatch('/^\d{4}-\d{2}-\d{2}T/');
});

it('writes plain lines again with LOG_STDERR_FORMATTER=default', function (): void {
    $line = stderrLogLine(['LOG_STDERR_FORMATTER' => 'default']);

    expect($line)->toMatch('/^\[[\d\-: .+T]+\] testing\.ERROR: Disk media is full/')
        ->and(json_decode($line, true))->toBeNull();
});

it('does not crash when the setting is empty, and writes plain lines', function (): void {
    expect(stderrLogLine(['LOG_STDERR_FORMATTER' => '']))->toContain('testing.ERROR: Disk media is full');
});

it('carries a logged exception’s stack trace in its JSON line, as the plain line does', function (): void {
    $call = 'error("Job failed", ["exception" => (function () { return new RuntimeException("It broke"); })()])';
    $json = json_decode(stderrLogLine(['LOG_STDERR_FORMATTER' => ImageFiles::runtimeEnvironment()['LOG_STDERR_FORMATTER']], $call), true, flags: JSON_THROW_ON_ERROR);

    expect($json['context']['exception'])->toHaveKey('trace')
        ->and($json['context']['exception']['class'])->toBe('RuntimeException')
        ->and($json['context']['exception']['trace'])->not->toBe([]);
});
