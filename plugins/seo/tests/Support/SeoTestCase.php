<?php

declare(strict_types=1);

namespace Teme\Seo\Tests\Support;

use App\Models\User;
use Teme\Testing\Person;
use Teme\Testing\PluginUnderTest;
use Teme\Testing\TemeTestCase;

require_once __DIR__.'/Writing.php';
require_once __DIR__.'/Fakes.php';

/**
 * What every Teme SEO test starts from: an administrator who enabled the
 * plugin, an editor to write and sign in as, and the plugin itself.
 */
abstract class SeoTestCase extends TemeTestCase
{
    protected Person $admin;

    protected Person $editor;

    protected PluginUnderTest $seo;

    protected function setUp(): void
    {
        parent::setUp();

        // The sitemap socket arrives in Teme 1.16 (issue 585); until the release stamps its @since, a build reports an older version.
        if (version_compare((string) config('teme.version'), '1.16.0', '<')) {
            config(['teme.version' => '1.16.0']);
        }

        $this->admin = $this->person('administrator');
        $this->editor = $this->person('editor');
        $this->seo = $this->plugin(dirname(__DIR__, 2))->enable($this->admin);
    }

    /**
     * Signs this person in to the admin for the requests that follow, in a
     * fresh session, as another browser would.
     */
    protected function signIn(Person $person): void
    {
        $this->flushSession();
        $this->actingAs(User::query()->findOrFail($person->id));
    }
}
