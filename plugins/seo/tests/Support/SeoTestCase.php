<?php

declare(strict_types=1);

namespace Teme\Seo\Tests\Support;

use App\Domain\Updates\TemeVersion;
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

        // Before a release stamps the contracts' @since, neither the build's Teme nor its plugin kit is as new as this plugin declares it needs.
        $needs = self::lowestTeme();

        if ($needs !== null && ! TemeVersion::meets('^'.$needs)) {
            config(['teme.version' => $needs]);
        }

        $this->admin = $this->person('administrator');
        $this->editor = $this->person('editor');
        $this->seo = $this->plugin(dirname(__DIR__, 2))->enable($this->admin);
    }

    /**
     * Returns the lowest Teme the plugin's manifest accepts, such as 1.16.0
     * for ^1.16, or null when it names none this can read.
     */
    private static function lowestTeme(): ?string
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/teme-plugin.json'), true);
        $requires = is_array($manifest) && is_array($manifest['requires'] ?? null) ? ($manifest['requires']['teme'] ?? null) : null;

        if (! is_string($requires) || preg_match('/^\^(\d+)\.(\d+)(?:\.(\d+))?$/', $requires, $found) !== 1) {
            return null;
        }

        return $found[1].'.'.$found[2].'.'.($found[3] ?? '0');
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
