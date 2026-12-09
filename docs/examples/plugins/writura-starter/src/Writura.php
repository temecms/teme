<?php

/**
 * The starter's plugin class: it draws the Jobs page in the admin. Its data and its
 * actions are left empty here, so the page shows its layout only.
 *
 * @package Writura
 * @license MIT
 */

declare(strict_types=1);

namespace KraftySprouts\Writura;

use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;

/**
 * Writura's entry point. It implements HasPluginPages, so Teme calls pageProps() to
 * fill the page and pageAct() when the page runs an action.
 */
final class Writura implements HasPluginPages, Plugin
{
    public function register(Hooks $hooks): void
    {
        //
    }

    public function precedence(): string
    {
        return 'plugin';
    }

    /**
     * The props the Jobs page is given. The starter has no jobs yet.
     *
     * @return array<string, mixed>
     */
    public function pageProps(string $page, PageRequest $request): array
    {
        return ['jobs' => []];
    }

    /**
     * Runs an action from the page. The starter refuses every action, with a sentence the page can show.
     *
     * @param  array<string, mixed>  $input
     */
    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        return ActionAnswer::refused('Writura doesn’t run this action yet.');
    }
}
