<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Decorator;

use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;

/**
 * Draws its own parts on Teme's screens, and says which part was asked for
 * and which file was open.
 */
final class Decorator implements HasPluginPages, Plugin
{
    public function register(Hooks $hooks): void {}

    public function pageProps(string $page, PageRequest $request): array
    {
        return ['page' => $page, 'media' => $request->query['media'] ?? null];
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        return ActionAnswer::accepted(['about' => "{$page}.{$action} ".($request->query['media'] ?? 'no file')]);
    }
}
