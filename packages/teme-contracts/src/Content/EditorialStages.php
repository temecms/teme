<?php

/**
 * How a plugin granted content.statuses makes stages while it runs, and moves
 * drafts between them.
 *
 * @package Teme
 * @since   1.42.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Content;

/**
 * How a plugin granted content.statuses makes stages while it runs, and moves
 * drafts between them: for stages people make on the plugin's own screen,
 * beside those its manifest declares. They show wherever a declared one does,
 * for every content type. A plugin has at most 12 in all.
 *
 * @since 1.42.0
 */
interface EditorialStages
{
    /**
     * The plugin's stages, declared and made, in their order.
     *
     * @return list<EditorialStage>
     *
     * @since 1.42.0
     */
    public function all(): array;

    /**
     * How many drafts are in the stage now, so a person can be asked where
     * they go before it is removed.
     *
     * @since 1.42.0
     */
    public function drafts(string $key): int;

    /**
     * Makes the stage, or changes the made one that has its key: its label,
     * its tone, its order and its permission. Drafts in it stay in it.
     * Refused for a stage the manifest declares, for a thirteenth, and for a
     * value that doesn't fit.
     *
     * @throws WriteRefused
     *
     * @since 1.42.0
     */
    public function save(EditorialStage $stage): void;

    /**
     * Removes a made stage. The drafts in it go to another of the plugin's
     * stages, or to none; no hook is sent for them. Refused for a stage the
     * manifest declares.
     *
     * @param  string|null  $draftsTo  the key of the stage its drafts go to, or null to leave them plain drafts
     *
     * @throws WriteRefused
     *
     * @since 1.42.0
     */
    public function remove(string $key, ?string $draftsTo): void;

    /**
     * Moves a draft to one of the plugin's stages, or to none, as a person
     * does in the editor: they must be allowed to edit it and hold the
     * stage's permission, and ContentStageChanged is sent.
     *
     * @param  string|null  $key  the stage's key, or null for a plain draft
     *
     * @throws WriteRefused
     *
     * @since 1.42.0
     */
    public function move(ItemRef $item, ?string $key, string $actingPersonId): void;
}
