<?php

/**
 * The person Home is drawn for, with what they may do on each listed type,
 * read once: every panel asks it, so none restates a policy rule. What a
 * person sees follows what they may do, never their role's name (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\Contents\Queries\ContentAbilities;
use App\Domain\Types\ContentType;
use App\Domain\Types\ContentTypeRegistry;
use App\Models\User;

final readonly class HomeViewer
{
    /**
     * @param  list<ContentType>  $listed  the types the lists show; one that isn't listed, such as a region, has its own screen
     * @param  array<string, list<string>>  $held  the ContentType::ACTIONS keys the person holds, by type; never ability names
     */
    private function __construct(public User $user, public array $listed, public array $held) {}

    public static function of(User $user, ContentTypeRegistry $types): self
    {
        $listed = array_values(array_filter($types->all(), fn (ContentType $type): bool => $type->listed));
        $held = [];

        foreach ($listed as $type) {
            $abilities = ContentAbilities::forUser($user, $type->key);

            $held[$type->key] = array_keys(array_filter([
                'edit.any' => $abilities->editAny,
                'edit.own' => $abilities->editOwn,
                'publish' => $abilities->publish,
                'create' => $user->can($type->ability('create')),
            ]));
        }

        return new self($user, $listed, $held);
    }

    public function id(): int
    {
        return (int) $this->user->getAuthIdentifier();
    }

    /** Whether the person holds every one of these actions on the type. */
    public function may(string $type, string ...$actions): bool
    {
        return array_diff($actions, $this->held[$type] ?? []) === [];
    }

    /**
     * The types on which the person holds all these actions.
     *
     * @return list<ContentType>
     */
    public function types(string ...$actions): array
    {
        return array_values(array_filter($this->listed, fn (ContentType $type): bool => $this->may($type->key, ...$actions)));
    }

    /**
     * The keys of the types on which the person holds all these actions.
     *
     * @return list<string>
     */
    public function keys(string ...$actions): array
    {
        return array_map(fn (ContentType $type): string => $type->key, $this->types(...$actions));
    }

    /** Whether the person works on everyone's posts, so Home shows the whole site's and not only theirs. */
    public function everyones(): bool
    {
        return $this->may(MainType::get()->key, 'edit.any');
    }
}
