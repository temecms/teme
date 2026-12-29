<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Adminpage;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Teme\Contracts\Admin\HasPluginPages;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\Plugin;

/**
 * Draws one page of its own in the admin. It counts the actions it is asked to
 * run, so a test can see whether an unauthorized request reached it.
 */
final class Adminpage implements HasPluginPages, Plugin
{
    /** How many actions the page has been asked to run. */
    public static int $acts = 0;

    public function register(Hooks $hooks): void
    {
        //
    }

    public function precedence(): string
    {
        return 'plugin';
    }

    public function pageProps(string $page, PageRequest $request): array
    {
        return ['count' => 3, 'title' => 'Jobs'];
    }

    public function pageAct(string $page, string $action, array $input, PageRequest $request): ActionAnswer
    {
        self::$acts++;

        if ($action === 'boom') {
            // Half its work first, which must not stay (issue 1497).
            DB::table('settings')->insert(['group_key' => 'plugin.adminpage', 'values' => '{}', 'version' => 1]);

            throw new RuntimeException('It broke.');
        }

        return ActionAnswer::accepted(['id' => $input['id'] ?? null]);
    }
}
