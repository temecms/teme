<?php

declare(strict_types=1);

namespace Teme\Seo\Tests;

use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\Queries\SettingsForm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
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

    #[TestDox('lists each part the sitemap offers as a switch, and greys a part hidden from search with the reason')]
    public function test_it_lists_each_part_as_a_switch_and_greys_a_hidden_part_with_the_reason(): void
    {
        seoWrite($this->editor, 'Feeding roses');
        $this->hideFromSearch(['hide_type_page' => true]);

        $this->signIn($this->admin);
        $this->get('/admin/plugin/seo/settings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('fields', function (iterable $fields): bool {
                $parts = collect($fields)->firstWhere('key', 'sitemap_parts');

                $this->assertSame('switches', $parts['type']);
                $this->assertSame(['sitemap' => true], $parts['enabledWhen']);
                $this->assertContains(['value' => 'items-post', 'label' => 'Posts', 'note' => null, 'unavailable' => null], $parts['choices']);
                $this->assertContains(['value' => 'items-page', 'label' => 'Pages', 'note' => null, 'unavailable' => 'Hidden from search in Settings › Search and social'], $parts['choices']);

                return true;
            }));
    }

    #[TestDox('leaves a part switched off out of /sitemap.xml, and its address then answers 404')]
    public function test_it_leaves_a_part_switched_off_out_of_the_sitemap(): void
    {
        seoWrite($this->editor, 'Feeding roses');

        $this->assertStringContainsString('/sitemap-items-post.xml', (string) $this->get('/sitemap.xml')->getContent());

        $this->seo->changeSettings(['sitemap_parts' => ['items-post']]);
        app()->forgetScopedInstances();

        $this->assertStringNotContainsString('/sitemap-items-post.xml', (string) $this->get('/sitemap.xml')->getContent());
        app()->forgetScopedInstances();
        $this->get('/sitemap-items-post.xml')->assertNotFound();
    }

    /**
     * Hides parts of the site from search in Settings › Search and social.
     *
     * @param  array<string, bool>  $values
     */
    private function hideFromSearch(array $values): void
    {
        $this->seo->changeSettings('seo', $values, $this->admin);
    }
}
