<?php

/**
 * Makes one of the site's new fediverse accounts at its /ap/ address
 * (proposal, Settled 3), with a key pair of its own whose private half is
 * encrypted as it is stored.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fediverse\Operations\Concerns;

use App\Domain\Fediverse\ActivityPub;
use App\Domain\Fediverse\Models\FediverseActor;
use App\Domain\Fediverse\Signatures\KeyPairs;

trait MakesLocalActors
{
    /**
     * Makes the blog's and the application's accounts, each once and never
     * under a name another account has: an imported one is kept as it is.
     */
    protected function makeSiteActors(bool $blogFollowable): null
    {
        $base = rtrim(url('/'), '/').'/'.ActivityPub::PREFIX;

        if (! FediverseActor::query()->where('kind', FediverseActor::BLOG)->exists() && ! self::taken('blog')) {
            $this->makeLocalActor(FediverseActor::BLOG, 'blog', $base.'/blog', $blogFollowable);
        }

        if (FediverseActor::query()->where('kind', FediverseActor::APPLICATION)->exists()) {
            return null;
        }

        // WordPress's plugin names the blog after the host by default, as Teme names the application: then it is "application" (issue 1507).
        $host = (string) (parse_url(url('/'), PHP_URL_HOST) ?: 'localhost');
        $name = self::taken($host) ? 'application' : $host;

        if (! self::taken($name)) {
            $this->makeLocalActor(FediverseActor::APPLICATION, $name, $base.'/application');
        }

        return null;
    }

    /**
     * Whether one of the site's accounts is called this already.
     */
    protected static function taken(string $username): bool
    {
        return FediverseActor::query()->whereRaw('lower(username) = ?', [mb_strtolower($username)])->exists();
    }

    protected function makeLocalActor(string $kind, string $username, string $uri, bool $enabled = true, ?string $personId = null): FediverseActor
    {
        $keys = app(KeyPairs::class)->make();
        $base = rtrim($uri, '/');

        return FediverseActor::query()->create([
            'kind' => $kind,
            'person_id' => $personId,
            'uri' => $uri,
            'username' => $username,
            'urls' => ['inbox' => $base.'/inbox', 'outbox' => $base.'/outbox', 'followers' => $base.'/followers', 'following' => $base.'/following'],
            'public_key_pem' => $keys['public'],
            'private_key' => $keys['private'],
            'enabled' => $enabled,
        ]);
    }
}
