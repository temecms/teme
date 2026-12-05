<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\Queries\SettingsForm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Teme\Seo\Tests\Support\SeoTestCase;

require_once __DIR__.'/Support/SeoTestCase.php';

/**
 * The Sitemap section of Teme SEO's settings, which chooses what the site's
 * sitemap lists through core's sitemap socket.
 */
final class SitemapTest extends SeoTestCase
{
    #[TestDox('lists the site in its sitemap until the main switch is turned off, and then /sitemap.xml and robots.txt’s line go')]
    public function test_it_lists_the_site_in_its_sitemap_until_the_main_switch_is_turned_off(): void
    {
        seoWrite($this->editor, 'Feeding roses');

        $this->get('/sitemap.xml')->assertOk();
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: ');

        $this->seo->changeSettings(['sitemap' => false]);
        app()->forgetScopedInstances();

        $this->get('/sitemap.xml')->assertNotFound();
        app()->forgetScopedInstances();
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap: ');
    }

    #[TestDox('writes nothing when someone who may not manage plugins saves the Sitemap section')]
    public function test_it_writes_nothing_when_someone_who_may_not_manage_plugins_saves_the_sitemap_section(): void
    {
        $before = DB::table('settings')->where('group_key', 'plugin.seo')->get()->all();
        $form = app(SettingsForm::class)->find('plugin.seo');

        $this->expectException(AuthorizationException::class);

        try {
            app(UpdateSettings::class)->execute(new UpdateSettingsInput('plugin.seo', ['sitemap' => false], [], [], $form['version'] ?? 0, (string) $this->editor->id));
        } finally {
            $this->assertEquals($before, DB::table('settings')->where('group_key', 'plugin.seo')->get()->all());
            app()->forgetScopedInstances();
            $this->get('/sitemap.xml')->assertOk();
        }
    }
}
