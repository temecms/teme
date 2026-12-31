<?php

/**
 * A reply is written, changed and taken back only by the remote account
 * itself, verified by its signature, as the inbox's job runs it: never by
 * a person, and never for another account.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Fediverse\Replies\Operations\Concerns;

use App\Domain\Comments\Models\Comment;
use App\Domain\Fediverse\Models\FediverseObject;
use App\Domain\Fediverse\Models\RemoteActor;
use App\Domain\Fediverse\Replies\Operations\Input\FediverseReplyInput;
use Illuminate\Auth\Access\AuthorizationException;

trait WrittenByTheSender
{
    /**
     * @throws AuthorizationException
     */
    protected function authorizeSender(FediverseReplyInput $input): RemoteActor
    {
        $remote = RemoteActor::query()->find($input->remoteActorId);

        if ($input->actorId() !== null || $input->sender === null || $remote === null || $remote->uri !== $input->sender->actorUri || $remote->gone_at !== null) {
            throw new AuthorizationException('Only the account that wrote a reply sends it.');
        }

        return $remote;
    }

    /**
     * Whether this account wrote the reply: the one kept with it; or, for a
     * reply an import brought, which holds none (issue 1506), an account on
     * the reply's own server whose address or profile the comment names as
     * its writer's.
     */
    protected static function wrote(RemoteActor $remote, FediverseObject $reply): bool
    {
        if ($reply->remote_actor_id !== null) {
            return $reply->remote_actor_id === $remote->id;
        }

        $host = fn (string $url): string => strtolower((string) parse_url($url, PHP_URL_HOST));
        $writer = rtrim((string) Comment::query()->whereKey($reply->comment_id)->value('author_url'), '/');

        return $writer !== ''
            && $host($reply->uri) !== '' && $host($reply->uri) === $host($remote->uri)
            && in_array($writer, [rtrim($remote->uri, '/'), rtrim((string) $remote->profile_url, '/')], true);
    }
}
