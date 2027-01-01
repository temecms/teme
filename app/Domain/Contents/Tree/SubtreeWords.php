<?php

/**
 * The words for moving the pages under a page (I-3363): the save's answer,
 * a page kept at its old address, and the background move's label,
 * progress and closing.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Contents\Tree;

use App\Domain\Contents\PlacedContent;

final class SubtreeWords
{
    /** The most kept pages a closing names. */
    public const int NAMED = 5;

    /**
     * Returns the answer to a save, `$saved`, with what it did to the pages
     * under the one saved after it: how many moved, how many a background job
     * moves, and each that kept its old address.
     *
     * @since 5.0.0
     *
     * @param  list<SubtreeOutcome>  $outcomes
     */
    public function after(string $saved, array $outcomes): string
    {
        $moved = array_sum(array_column($outcomes, 'moved'));
        $queued = array_sum(array_column($outcomes, 'queued'));
        $kept = array_slice(array_merge([], ...array_column($outcomes, 'kept')), 0, self::NAMED);

        return implode(' ', array_filter([
            $saved,
            $moved > 0 ? trans_choice('The page under it moved too.|The :count pages under it moved too.', $moved) : null,
            $queued > 0 ? trans_choice('The page under it is moving now, and keeps answering at its old address until it has.|The :count pages under it are moving now, and each keeps answering at its old address until it has.', $queued) : null,
            ...array_map(fn (array $page): string => $this->kept($page['title'], $page['path'], $page['address'], $page['holder']), $kept),
        ]));
    }

    /**
     * Returns the answer to a page moved in the tree (issue 57): where it is
     * now, and what happened to the pages under it.
     *
     * @since 5.0.0
     *
     * @param  list<SubtreeOutcome>  $outcomes
     */
    public function placed(PlacedContent $placed, array $outcomes): string
    {
        $title = ['title' => '“'.($placed->title === '' ? __('Untitled') : $placed->title).'”'];

        return $this->after(match (true) {
            $placed->addressAfter !== $placed->addressBefore && $placed->addressAfter !== null => __(':title is now at :address. The old address leads there.', [...$title, 'address' => $placed->addressAfter]),
            $placed->step < 0 => __(':title moved up.', $title),
            $placed->step > 0 => __(':title moved down.', $title),
            default => __(':title moved.', $title),
        }, $outcomes);
    }

    /**
     * Returns the line for a page that kept its old address.
     */
    public function kept(string $title, string $old, string $address, string $holder): string
    {
        return __(':title keeps its address :old, because :address is used by :holder.', ['title' => '“'.$title.'”', 'old' => $old, 'address' => $address, 'holder' => $holder]);
    }

    /**
     * Returns the background move's label in the jobs indicator.
     */
    public function label(string $title): string
    {
        return __('Moving the addresses under :title', ['title' => '“'.$title.'”']);
    }

    /**
     * Returns the background move's progress.
     */
    public function progress(int $done, int $total): string
    {
        return __(':done of :total pages', ['done' => $done, 'total' => $total]);
    }

    /**
     * Returns the background move's closing words, naming at most five kept pages.
     *
     * @param  list<string>  $keptTitles
     */
    public function finished(int $count, string $title, int $kept, array $keptTitles): string
    {
        $done = $count === 1
            ? __('Moved the addresses of the page under :title', ['title' => '“'.$title.'”'])
            : __('Moved the addresses of :count pages under :title', ['count' => $count, 'title' => '“'.$title.'”']);

        if ($kept === 0) {
            return $done.'.';
        }

        $named = array_map(fn (string $each): string => '“'.$each.'”', array_slice($keptTitles, 0, self::NAMED));
        $titles = implode(', ', $named);

        if ($kept > count($named)) {
            $titles .= ' '.__('and :more more', ['more' => $kept - count($named)]);
        }

        return $done.__(", and kept :kept at their old address because the new one is someone else's: :titles.", ['kept' => $kept, 'titles' => $titles]);
    }

    /**
     * Returns the failure when the page the move was under no longer exists.
     */
    public function rootGone(): string
    {
        return __('The page these were under no longer exists, so nothing more moved.');
    }

    /**
     * Returns the failure when the move's person may no longer change the page.
     */
    public function notPermitted(string $name, string $title): string
    {
        return __(':name may no longer change :title, so the pages under it stopped moving. Someone who may can retry.', ['name' => $name, 'title' => '“'.$title.'”']);
    }
}
