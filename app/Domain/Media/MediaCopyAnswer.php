<?php

/**
 * What a request for an image copy is answered with: the file, a redirect to
 * a copy that exists while the one asked for is made on the queue, a wait, or
 * nothing at all.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media;

final readonly class MediaCopyAnswer
{
    public const string FILE = 'file';

    public const string REDIRECT = 'redirect';

    public const string WAIT = 'wait';

    public const string MISSING = 'missing';

    private function __construct(
        public string $kind,
        public ?string $path = null,
        public ?string $extension = null,
        public ?string $address = null,
    ) {}

    /** The copy, as the public disk holds it at $path. */
    public static function file(string $path, string $extension): self
    {
        return new self(self::FILE, $path, $extension);
    }

    /** Another copy of the same image at $address, until the one asked for is made. */
    public static function redirect(string $address): self
    {
        return new self(self::REDIRECT, address: $address);
    }

    /** No copy to show yet: it is being made, or couldn't be made just now. */
    public static function wait(): self
    {
        return new self(self::WAIT);
    }

    /** No such copy, and none to be made. */
    public static function missing(): self
    {
        return new self(self::MISSING);
    }
}
