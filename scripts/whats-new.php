<?php

declare(strict_types=1);

/*
 * The file a GitHub Release carries with what is new in it, for the image
 * workflow's release job (issue 1918): the version's folder in
 * resources/whats-new, its pictures inside. A version with no folder writes
 * nothing; one that breaks a rule stops the release. Runs on the runner's own
 * PHP, 8.3 or later, with nothing installed.
 *
 *   php scripts/whats-new.php 5.0.0 whats-new.json
 */

use App\Domain\Updates\WhatsNew\WordsFormat;

require_once dirname(__DIR__).'/app/Domain/Updates/WhatsNew/WordsFormat.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php scripts/whats-new.php <version> <file to write> [folder of the versions]\n");
    exit(2);
}

[, $version, $file] = $argv;
$folder = ($argv[3] ?? dirname(__DIR__).'/resources/whats-new')."/{$version}";
$read = WordsFormat::inFolder($folder);

if ($read === null) {
    echo "Teme {$version} has no words of its own: its page shows the changelog's.\n";
    exit(0);
}

if ($read['problems'] !== []) {
    fwrite(STDERR, "{$folder}/words.json:\n- ".implode("\n- ", $read['problems'])."\n");
    exit(1);
}

$contents = WordsFormat::file($version, $read['words'], $read['pictures']);

if (strlen($contents) > WordsFormat::MOST_BYTES) {
    fwrite(STDERR, "The words of {$version} and their pictures are larger than a site reads.\n");
    exit(1);
}

file_put_contents($file, $contents);
echo "Wrote {$file}: ".count($read['words']['highlights']).' highlights, '.count($read['words']['small'])." smaller changes.\n";
