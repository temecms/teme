<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Drafter;

use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;

/**
 * Draws its own parts in the editor and the picture picker. It remembers the
 * item each part was asked with, and gives the picture a test names.
 */
final class Drafter implements HasPluginPages, Plugin
{
    /** @var list<array{0: string, 1: mixed}> each page or action asked for, with the item */
    public static array $asked = [];

    /** The library picture its tab brings in. */
    public static string $picture = '';

    public function register(Hooks $hooks): void {}

    public function pageProps(string $page, PageRequest $request): array
    {
        self::$asked[] = [$page, $request->query['item'] ?? null];

        return ['suggestion' => ['from' => 'The ferry leave at nine.', 'to' => 'The ferry leaves at nine.'], 'networks' => ['X', 'Bluesky']];
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        self::$asked[] = ["{$page}.{$action}", $request->query['item'] ?? null];

        return ActionAnswer::accepted(['mediaId' => self::$picture]);
    }
}
