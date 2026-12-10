<?php

/**
 * What the content tools ask about the acting person, in one place: who
 * they are, which listed types they may open the list of, and whether they
 * may read or change an item. Every answer is the person's own right, read
 * now, as the screens read it.
 *
 * @package Teme
 * @since   1.24.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai\Agent\Tools;

use App\Domain\Ai\Agent\ToolCallContext;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Visibility;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Domain\Users\Actors;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class ToolAccess
{
    /**
     * The person the call runs as, or null when they are gone.
     */
    public static function person(ToolCallContext $context): ?User
    {
        return app(Actors::class)->find($context->actingPersonId);
    }

    /**
     * The listed types whose list the person may open (their create ability, as the list's gate asks).
     *
     * @return list<ContentType>
     */
    public static function types(User $person): array
    {
        return array_values(array_filter(
            app(ContentTypeRegistry::class)->all(),
            fn (ContentType $type): bool => $type->listed && $person->can($type->ability('create')),
        ));
    }

    /**
     * Whether the person may read the item: it is published and public, or they may edit it.
     */
    public static function mayRead(User $person, Content $content): bool
    {
        return self::mayChange($person, $content)
            || ($content->status === 'published' && $content->visibility === Visibility::Public);
    }

    /**
     * Whether the person may edit the item (ContentPolicy::update).
     */
    public static function mayChange(User $person, Content $content): bool
    {
        return Gate::forUser($person)->allows('update', $content);
    }

    /**
     * The type with this key, or null when there is none.
     */
    public static function typeOf(string $key): ?ContentType
    {
        $types = app(ContentTypeRegistry::class);

        return $types->has($key) ? $types->get($key) : null;
    }
}
