<?php

/**
 * An item is about to be saved: asked before anything is checked or
 * written, so a plugin can change its title or fields first.
 *
 * @package Teme
 * @since   1.16.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

use Teme\Contracts\Hooks\HookContract;
use Teme\Contracts\Hooks\Transform;

/**
 * An item is about to be saved as a new draft or a saved draft. It is asked
 * before core checks the save and before the Operation's transaction opens:
 * a listener is `fn (SaveDraftValues $values, BeforeSaveChange $hook):
 * SaveDraftValues` and returns the title and fields to save. Core then checks
 * the changed values as it checks any save, and BeforeSave is asked with
 * them, so a change can't slip past either.
 *
 * Listeners run one after another, each given what the one before returned.
 * One that fails, answers anything but SaveDraftValues, or takes too long is
 * recorded as a fault and its change is dropped. The person saving is told
 * which plugins changed which fields.
 *
 * It is asked when a draft is created or saved, and when a person presses
 * Save draft in the editor. It is never asked while a person types: not
 * for an autosave, the editor's timed checkpoint, or the save made when
 * they leave. Nor is it asked for a restore, an import run, an AI
 * suggestion, a plugin's own writes, a publish or a schedule.
 *
 * Its values come before core's checks, so a listener must not trust them.
 *
 * Listening needs the content.write capability.
 *
 * @since 1.16.0
 */
#[HookContract(capability: 'content.write')]
final readonly class BeforeSaveChange implements Transform
{
    /**
     * @param  string|null  $itemId  the item's ID, or null for an item not yet created
     * @param  string  $type  the item's content type
     * @param  string|null  $language  the item's language, or null for the site's default
     * @param  string|null  $actorId  the account ID of the person saving it, or null when none
     * @param  string  $kind  `create` for a new draft, `save` for a saved draft or a Save draft
     * @param  array<mixed>  $document  the document as it would be saved, as Tiptap JSON, to read only
     * @param  SaveDraftValues  $values  the title and fields before any listener changed them
     *
     * @since 1.16.0
     */
    public function __construct(
        public ?string $itemId,
        public string $type,
        public ?string $language,
        public ?string $actorId,
        public string $kind,
        public array $document,
        public SaveDraftValues $values,
    ) {}

    /** @since 1.16.0 */
    public static function valueType(): string
    {
        return SaveDraftValues::class;
    }

    /** @since 1.16.0 */
    public function value(): mixed
    {
        return $this->values;
    }
}
