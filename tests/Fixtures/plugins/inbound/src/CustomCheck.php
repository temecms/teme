<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Inbound;

use RuntimeException;
use Teme\Contracts\Routes\InboundVerifier;
use Teme\Contracts\Routes\PublicRequest;

/**
 * Accepts a POST when the X-Custom header equals the secret, and breaks on
 * "malformed", as a signature's parser may.
 */
final class CustomCheck implements InboundVerifier
{
    public function verify(PublicRequest $request, string $secret): bool
    {
        if (($request->headers['x-custom'] ?? '') === 'malformed') {
            throw new RuntimeException('inbound fixture can’t read that signature');
        }

        return hash_equals($secret, $request->headers['x-custom'] ?? '');
    }
}
