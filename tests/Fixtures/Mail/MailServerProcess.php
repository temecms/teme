<?php

declare(strict_types=1);

namespace Tests\Fixtures\Mail;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * A mail server on 127.0.0.1 for one email (mail-server.php), whose own
 * certificate this process trusts until it is stopped.
 */
final class MailServerProcess
{
    private function __construct(private readonly Process $process, public readonly int $port, private readonly string $folder) {}

    /** @param  'takes'|'sign-in'|'sender'|'open'  $how */
    public static function that(string $how): self
    {
        $folder = sys_get_temp_dir().'/teme-mail-'.bin2hex(random_bytes(6));
        mkdir($folder);
        (new Process(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=localhost', '-addext', 'subjectAltName=DNS:localhost', '-keyout', 'key.pem', '-out', 'cert.pem'], $folder))->mustRun();
        file_put_contents("{$folder}/both.pem", file_get_contents("{$folder}/cert.pem").file_get_contents("{$folder}/key.pem"));
        // OpenSSL reads it as each connection is made.
        putenv("SSL_CERT_FILE={$folder}/cert.pem");

        $process = new Process([PHP_BINARY, __DIR__.'/mail-server.php', "{$folder}/both.pem", "{$folder}/told.txt", $how]);
        $process->start();
        $process->waitUntil(fn (string $type, string $output): bool => str_contains($output, "\n"));
        $port = (int) $process->getOutput();

        if ($port === 0) {
            throw new RuntimeException('The mail server didn’t start: '.$process->getErrorOutput());
        }

        return new self($process, $port, $folder);
    }

    /** What it was told, each line marked + once the connection was encrypted. */
    public function told(): string
    {
        return is_file("{$this->folder}/told.txt") ? (string) file_get_contents("{$this->folder}/told.txt") : '';
    }

    public function stop(): void
    {
        $this->process->stop(1);
        putenv('SSL_CERT_FILE');

        foreach (glob("{$this->folder}/*") ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->folder);
    }
}
