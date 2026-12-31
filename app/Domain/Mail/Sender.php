<?php

/**
 * Who the site's email comes from: the address and the name beside it.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Mail;

use Symfony\Component\Mime\Address;

final readonly class Sender
{
    public function __construct(public string $address, public string $name) {}

    public function mime(): Address
    {
        return new Address($this->address, $this->name);
    }
}
