<?php

declare(strict_types=1);

use App\Domain\Import\File\ExportPeek;
use App\Domain\Import\File\FileLimit;

it('refuses a DOCTYPE before the root, never one in a post’s text (issue 1556)', function (): void {
    $rss = '<rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/"><channel><item><![CDATA[<!DOCTYPE html>]]></item>';

    expect(ExportPeek::refuse('<?xml version="1.0"?><!-- made by WordPress -->'.$rss))->toBeNull()
        ->and(ExportPeek::refuse('<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY x "y">]>'.$rss))->toBe(ExportPeek::REFUSED);
});

it('says an upload limit as it is (issue 1562)', function (int $megabytes, string $words): void {
    expect(FileLimit::words($megabytes))->toBe($words);
})->with([[500, '500 MB'], [1024, '1 GB'], [1536, '1.5 GB'], [2047, '1.9 GB'], [10240, '10 GB']]);
