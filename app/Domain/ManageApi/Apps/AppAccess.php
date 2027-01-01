<?php

/**
 * What an administrator ticks for an app or an AI assistant (issue 1880),
 * each a few of the management API's abilities in words a person chooses by,
 * and the four ready sets of them.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\ManageApi\Apps;

use App\Domain\ManageApi\ApiAbility;

enum AppAccess: string
{
    case Read = 'read';
    case Draft = 'draft';
    case Publish = 'publish';
    case Trash = 'trash';
    case Delete = 'delete';
    case Media = 'media';
    case Terms = 'terms';
    case Structure = 'structure';
    case Tools = 'tools';

    /**
     * The abilities it stands for. Several need the site's people, terms or
     * media looked up, so they bring that with them.
     *
     * @return list<ApiAbility>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Read => [ApiAbility::SiteRead, ApiAbility::ContentRead, ApiAbility::MediaRead],
            self::Draft => [ApiAbility::SiteRead, ApiAbility::ContentWrite, ApiAbility::ContentChange],
            self::Publish => [ApiAbility::ContentPublish],
            self::Trash => [ApiAbility::ContentTrash],
            self::Delete => [ApiAbility::ContentDelete],
            self::Media => [ApiAbility::MediaRead, ApiAbility::MediaWrite],
            self::Terms => [ApiAbility::SiteRead, ApiAbility::TermsWrite],
            self::Structure => [ApiAbility::StructureWrite],
            self::Tools => [ApiAbility::SiteRead, ApiAbility::ToolsRun],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Read => __('Find and read everything'),
            self::Draft => __('Write and change drafts'),
            self::Publish => __('Publish and change what is live'),
            self::Trash => __('Move to the trash and bring back'),
            self::Delete => __('Delete for good'),
            self::Media => __('Add pictures and describe them'),
            self::Terms => __('Add, rename and remove them'),
            self::Structure => __('Change content types, fields and taxonomies'),
            self::Tools => __('Run your plugins’ tools'),
        };
    }

    public function hint(): ?string
    {
        return match ($this) {
            self::Read => __('Drafts and scheduled posts too, and older versions.'),
            self::Draft => __('Title, text, cover, categories and search details.'),
            self::Publish => __('Also schedule, unpublish, and go back to an older version.'),
            self::Trash => __('Posts, pages and pictures.'),
            self::Delete => __('Only what is in the trash already. This can’t be undone.'),
            self::Media => __('And find the ones you already have.'),
            self::Terms => null,
            self::Structure => __('A type is deleted only when it is empty. A removed field keeps what was written in it.'),
            self::Tools => __('With a preview first.'),
        };
    }

    /** Whether the screen says "Take care" beside it. */
    public function risky(): bool
    {
        return $this === self::Delete || $this === self::Structure;
    }

    /**
     * The ticks in the groups the screens draw them in.
     *
     * @return list<array{label: string, ticks: list<array{value: string, label: string, hint: string|null, risky: bool}>}>
     */
    public static function groups(): array
    {
        $groups = [
            [__('Posts and pages'), [self::Read, self::Draft, self::Publish, self::Trash, self::Delete]],
            [__('Pictures and files'), [self::Media]],
            [__('Categories and tags'), [self::Terms]],
            [__('How the site is built'), [self::Structure]],
            [__('Plugins'), [self::Tools]],
        ];

        return array_map(fn (array $group): array => [
            'label' => $group[0],
            'ticks' => array_map(fn (self $tick): array => ['value' => $tick->value, 'label' => $tick->label(), 'hint' => $tick->hint(), 'risky' => $tick->risky()], $group[1]),
        ], $groups);
    }

    /**
     * The ready sets, from the least to the most.
     *
     * @return list<array{value: string, label: string, hint: string, may: list<string>}>
     */
    public static function sets(): array
    {
        $values = fn (self ...$ticks): array => array_values(array_map(fn (self $tick): string => $tick->value, $ticks));

        return [
            ['value' => 'read', 'label' => __('Only read'), 'hint' => __('It finds and reads posts. It changes nothing.'), 'may' => $values(self::Read)],
            ['value' => 'drafts', 'label' => __('Write drafts'), 'hint' => __('It writes and changes drafts and adds pictures. A person publishes.'), 'may' => $values(self::Read, self::Draft, self::Media)],
            ['value' => 'publish', 'label' => __('Write and publish'), 'hint' => __('It does a writer’s whole job, on live posts too.'), 'may' => $values(self::Read, self::Draft, self::Publish, self::Trash, self::Media, self::Terms, self::Tools)],
            ['value' => 'all', 'label' => __('Everything here'), 'hint' => __('It can also delete for good and change how the site is built.'), 'may' => $values(...self::cases())],
        ];
    }

    /**
     * The abilities the named ticks stand for, in the list's order; a name
     * that isn't one stands for nothing.
     *
     * @param  array<array-key, mixed>  $ticks
     *
     * @return list<string>
     */
    public static function abilitiesOf(array $ticks): array
    {
        $abilities = [];

        foreach ($ticks as $tick) {
            foreach ((is_string($tick) ? self::tryFrom($tick) : null)?->abilities() ?? [] as $ability) {
                $abilities[] = $ability->value;
            }
        }

        return array_values(array_intersect(ApiAbility::values(), $abilities));
    }

    /**
     * What these abilities come to, in a sentence for the page after Allow.
     *
     * @param  list<string>  $abilities
     */
    public static function inWords(array $abilities): string
    {
        $may = self::ticksOf($abilities);
        $set = array_find(self::sets(), fn (array $set): bool => count($set['may']) === count($may) && array_diff($set['may'], $may) === []);

        return match ($set['value'] ?? null) {
            'read' => __('It may only read.'),
            'drafts' => __('It may write drafts.'),
            'publish' => __('It may write and publish.'),
            'all' => __('It may do everything here.'),
            default => __('It may do what you ticked.'),
        };
    }

    /**
     * The ticks whose every ability is among these.
     *
     * @param  list<string>  $abilities
     *
     * @return list<string>
     */
    public static function ticksOf(array $abilities): array
    {
        return array_values(array_map(
            fn (self $tick): string => $tick->value,
            array_filter(self::cases(), fn (self $tick): bool => array_all($tick->abilities(), fn (ApiAbility $ability): bool => in_array($ability->value, $abilities, true))),
        ));
    }
}
