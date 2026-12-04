<?php

/**
 * One request a gate refused: which plugin's rules, the status and text it
 * answers with, and the scope the request was in.
 *
 * @package Teme
 * @since   1.11.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Security\Gates;

use Illuminate\Http\Response;

final readonly class GateRefusal
{
    public function __construct(
        public string $plugin,
        public int $status,
        public string $message,
        public string $scope,
    ) {}

    /**
     * The answer: short plain text, never stored by any cache, and for the
     * rate, when to try again.
     */
    public function response(): Response
    {
        $headers = [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($this->status === 429) {
            $headers['Retry-After'] = '60';
        }

        $text = $this->message !== '' ? $this->message : match ($this->status) {
            429 => __('Too many requests. Please try again in a minute.'),
            451 => __('This site isn’t available where you are.'),
            default => __('This site refused the request.'),
        };

        return new Response($text."\n", $this->status, $headers);
    }
}
