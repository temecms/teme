<?php

/**
 * What waits for this person, in one panel: posts sent back to them, posts
 * they may review, comments on what they look after, and new versions of
 * plugins and themes for whoever installs them. The page puts the site
 * status's problems among them, which every screen has already. A comment or
 * review nobody waits for costs one read of an index that holds only what
 * waits (issue 1900).
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Dashboard\Panels;

use App\Domain\Comments\CommentStatus;
use App\Domain\Comments\Queries\CommentScope;
use App\Domain\Comments\Queries\CommentsWaiting;
use App\Domain\Dashboard\DashboardPanelData;
use App\Domain\Dashboard\HomeViewer;
use App\Domain\Dashboard\MainType;
use App\Domain\Extensions\ExtensionsAccess;
use App\Domain\Extensions\Queries\ExtensionsScreen;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Themes\Theme;
use App\Domain\Themes\ThemeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class NeedsYou implements DashboardPanelData
{
    /** The most posts sent back shown one by one, and the reviews a person can open from here. */
    private const int NAMED = 3;

    public function __construct(
        private ReturnedToMe $returned,
        private CommentsWaiting $waiting,
        private ExtensionsScreen $extensions,
        private PluginRegistry $plugins,
        private ThemeRegistry $themes,
    ) {}

    public function isFor(HomeViewer $viewer): bool
    {
        return true;
    }

    public function data(HomeViewer $viewer): array
    {
        return [
            'returned' => $this->returned->rows($viewer->user, $viewer->listed, self::NAMED),
            'reviews' => $this->reviews($viewer),
            'comments' => $this->comments($viewer),
            'updates' => $this->updates($viewer),
        ];
    }

    /**
     * @return array{count: int, oldest: string, url: string, first: list<array{id: string, title: string, by: string|null, at: string, url: string}>}|null
     */
    private function reviews(HomeViewer $viewer): ?array
    {
        $types = $viewer->keys('publish', 'edit.any');

        if ($types === []) {
            return null;
        }

        $waiting = fn () => DB::table('content_reviews')
            ->join('contents', 'contents.id', '=', 'content_reviews.content_id')
            ->whereNull('content_reviews.decided_at')
            ->whereNull('contents.deleted_at')
            ->whereIn('contents.type', $types);
        $first = $waiting()
            ->leftJoin('users', 'users.id', '=', 'content_reviews.submitted_by')
            ->orderBy('content_reviews.submitted_at')->orderBy('content_reviews.id')
            ->limit(self::NAMED)
            ->get(['contents.id', 'contents.title', 'content_reviews.submitted_at', 'users.name']);

        if ($first->isEmpty()) {
            return null;
        }

        $rows = $first->map(fn (object $row): array => [
            'id' => (string) $row->id,
            'title' => (string) $row->title,
            'by' => $row->name === null ? null : (string) $row->name,
            'at' => CarbonImmutable::parse($row->submitted_at)->toIso8601String(),
            'url' => route('content.edit', ['content' => $row->id], false),
        ])->values()->all();

        return [
            'count' => $first->count() < self::NAMED ? $first->count() : $waiting()->count(),
            'oldest' => $rows[0]['at'],
            // The review filter, not the In review tab, which leaves out a live article whose update waits.
            'url' => route('content.index', ['type' => MainType::get()->segment, 'tab' => 'all', 'review' => 'pending'], false),
            'first' => $rows,
        ];
    }

    /**
     * @return array{count: int, newest: string|null, everyones: bool, url: string}|null
     */
    private function comments(HomeViewer $viewer): ?array
    {
        $count = $this->waiting->countFor($viewer->user);

        if ($count === 0) {
            return null;
        }

        $scope = CommentScope::forViewer($viewer->user);
        $newest = DB::table('comments')
            ->join('contents', 'contents.id', '=', 'comments.content_id')
            ->where('comments.status', CommentStatus::PENDING)
            ->whereNull('contents.deleted_at');
        $scope->constrain($newest);
        $at = $newest->orderByDesc('comments.id')->value('comments.created_at');

        return [
            'count' => $count,
            'newest' => $at === null ? null : CarbonImmutable::parse($at)->toIso8601String(),
            'everyones' => $scope->everyItem || $scope->everyItemOf !== [],
            'url' => route('comments.index', ['view' => 'pending'], false),
        ];
    }

    /**
     * New versions of plugins and themes that the installer found.
     *
     * @return array{plugins: list<string>, themes: list<string>, url: string}|null
     */
    private function updates(HomeViewer $viewer): ?array
    {
        // The packages' files are read only once something newer was found.
        if (! $viewer->user->can(ExtensionsAccess::INSTALL) || ! DB::table('extension_updates')->exists()) {
            return null;
        }

        $plugins = [];
        $themes = [];

        foreach (array_keys($this->extensions->updates()['updates']) as $package) {
            $plugin = $this->plugins->find($package);

            if ($plugin !== null) {
                $plugins[] = $plugin->manifest?->label() ?? $package;

                continue;
            }

            $theme = array_find($this->themes->all(), fn (Theme $theme): bool => str_ends_with($theme->path, '/'.$package));
            $themes[] = $theme?->manifest?->name() ?? $package;
        }

        return $plugins === [] && $themes === [] ? null : [
            'plugins' => $plugins,
            'themes' => $themes,
            'url' => $plugins === [] ? route('themes.index', [], false) : route('plugins.index', ['tab' => 'updates'], false),
        ];
    }
}
