<?php

/**
 * Where media lives, and the variants made of each image.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

/*
 * docs/architecture/media.md, "Storage" and "Variants". Where media lives is
 * the operator's environment (I-3456): MEDIA_STORAGE names a location, which
 * gives both roles their disks; MEDIA_DISK and MEDIA_ORIGINALS_DISK override
 * one role each, for a site that keeps originals on the server.
 */
$locations = [
    'server' => ['public' => 'media', 'originals' => 'media-originals'],
    'bucket' => ['public' => 'media-bucket', 'originals' => 'media-originals-bucket'],
];

$storage = (string) env('MEDIA_STORAGE', 'server');

return [
    'locations' => $locations,

    // An unknown MEDIA_STORAGE names a disk that doesn't exist, so its first use fails loudly.
    'disk' => env('MEDIA_DISK') ?: ($locations[$storage]['public'] ?? "unknown-media-storage-{$storage}"),

    'originals_disk' => env('MEDIA_ORIGINALS_DISK') ?: ($locations[$storage]['originals'] ?? "unknown-media-storage-{$storage}"),

    // gd or imagick. GD cannot read HEIC or HEIF.
    'image_driver' => env('MEDIA_IMAGE_DRIVER', 'gd'),

    // How long a signed address to an original in a bucket works.
    'original_link_seconds' => 300,

    // A copy is made while the reader waits only when its original is no bigger than this many
    // megapixels, which a request can decode and encode in about six seconds; a bigger one is made on
    // the queue (docs/architecture/media.md, "Copies made when first needed").
    'copy_budget_megapixels' => 24,

    // One maker per copy: the lock lasts this long, and a reader waits for the maker up to the wait.
    'copy_lock_seconds' => 30,
    'copy_lock_wait' => 8,
];
