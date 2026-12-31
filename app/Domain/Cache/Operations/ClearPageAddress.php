<?php

/**
 * Clears the saved copies of one address by hand, for whoever holds
 * page-cache.clear (issue 205): every copy at it, in any case or query, once
 * the change commits, and the CDN's in front. The rest stay saved, and the
 * security log says nothing, since nothing else on the site changes. Refused
 * while the page cache is off, and for an address that isn't on this site.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Cache\Operations;

use App\Domain\Cache\Operations\Input\ClearPageAddressInput;
use App\Domain\Cache\PageCache;
use App\Domain\Cache\PageStore;
use App\Domain\Cache\PageTags;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class ClearPageAddress extends BaseOperation
{
    /** The longest address taken, in characters. */
    private const int LONGEST = 2048;

    public function __construct(private readonly Actors $actors, private readonly PageStore $store) {}

    protected function authorize(OperationInput $input): void
    {
        /** @var ClearPageAddressInput $input */
        if ($this->actors->find($input->actorId())?->can('page-cache.clear') !== true) {
            throw new AuthorizationException('Not permitted to clear the page cache.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var ClearPageAddressInput $input */
        if (! PageCache::enabled()) {
            throw ValidationException::withMessages(['address' => [__('The page cache is off, so there’s nothing to clear.')]]);
        }

        if (self::path($input->address) === null) {
            throw ValidationException::withMessages(['address' => [__('Type an address on this site, starting with /.')]]);
        }
    }

    /**
     * @return array{path: string, copies: int} the path cleared, and how many saved copies it had
     */
    protected function perform(OperationInput $input): array
    {
        /** @var ClearPageAddressInput $input */
        $path = (string) self::path($input->address);
        $address = PageTags::url($path);
        $copies = $this->store->count($address);

        $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::SITE, $address, [$address]));

        return ['path' => $path, 'copies' => $copies];
    }

    /**
     * The path of an address on this site, without its query or fragment,
     * or null for anything else. Not parse_url(), which reads the end of
     * `/news:80` as a port.
     */
    private static function path(string $address): ?string
    {
        $address = trim($address);

        if ($address === '' || mb_strlen($address) > self::LONGEST) {
            return null;
        }

        if (preg_match('~^https?://([^/?#]*)(.*)$~is', $address, $parts) === 1) {
            $site = preg_replace('~^https?://~i', '', rtrim(url('/'), '/'));

            if (mb_strtolower($parts[1]) !== mb_strtolower((string) $site)) {
                return null;
            }

            $address = str_starts_with($parts[2], '/') ? $parts[2] : '/'.$parts[2];
        }

        // `//host/path` is another site's address, never a path here.
        if (! str_starts_with($address, '/') || str_starts_with($address, '//')) {
            return null;
        }

        return substr($address, 0, strcspn($address, '?#'));
    }
}
