<?php

declare(strict_types=1);

use App\Domain\Addresses\AddressSettings;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\ImportPhases;
use App\Domain\Import\Phases\Settings\SitemapAddresses;
use App\Domain\Import\Phases\Settings\SiteSettingsStep;
use App\Domain\Import\Queries\ImportScreen;
use App\Domain\Seo\SearchAndSocial;
use App\Domain\Seo\SocialCards;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Teme\Contracts\Settings\SettingsReader;
use Tests\Fixtures\Import\ImportRecords;
use Tests\Fixtures\Import\OldSite;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    config(['app.url' => 'http://localhost']);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->source, $this->run, $this->token] = OldSite::running('settings');
});

/**
 * The step run as the operator; its messages, and the codes among them.
 *
 * @return list<ImportMessage>
 */
function ssRun(string $source, string $run, OldSite $site): array
{
    $said = scElevated(fn (): array => OldSite::walk(app(SiteSettingsStep::class), OldSite::context($source, $run), $site));
    app()->forgetInstance(AddressSettings::class);

    return $said;
}

/**
 * @param  list<ImportMessage>  $said
 *
 * @return list<string>
 */
function ssCodes(array $said): array
{
    return array_map(fn (ImportMessage $message): string => $message->code, $said);
}

it('copies the title, the tagline, posts per page, the feeds and the search engines’ switch, unescaped once (I-342)', function (): void {
    $said = ssRun($this->source, $this->run, (new OldSite)->options(['blogname' => 'Tom &amp; Jerry’s', 'blogdescription' => 'Notes &lt;from&gt; the harbour', 'posts_per_page' => '-1', 'posts_per_rss' => '250', 'rss_use_excerpt' => '1', 'blog_public' => '0']));
    $settings = app(SettingsReader::class);

    expect($settings->string('general', 'site_title'))->toBe('Tom & Jerry’s')
        ->and($settings->string('general', 'tagline'))->toBe('Notes <from> the harbour')
        ->and($settings->int('reading', 'posts_per_page'))->toBe(100)
        ->and($settings->int('reading', 'feed_items'))->toBe(100)
        ->and($settings->string('reading', 'feed_content'))->toBe('excerpt')
        ->and($settings->bool('seo', 'discourage_search_engines'))->toBeTrue()
        ->and(ssCodes($said))->toBe(['setting.discouraged', 'setting.not-carried'])
        ->and($said[0]->message)->toBe('The old site asked search engines to stay away, so this one does too. Switch it off in Settings › Search and social once the site should be found.')
        ->and($said[1]->message)->toBe('The old site’s date format (j F Y), time format (H:i) and first day of the week aren’t kept: Teme writes dates as the site’s language does.');
});

it('leaves a site that asks search engines to stay away as it is, and says so (issue 2100)', function (): void {
    $version = (int) (DB::table('settings')->where('group_key', 'seo')->value('version') ?? 0);
    app()->call(fn (): mixed => scElevated(fn (): mixed => app(UpdateSettings::class)->execute(new UpdateSettingsInput('seo', ['discourage_search_engines' => true], [], [], $version, (string) $this->admin->id))));

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['blog_public' => '1']));

    expect(app(SettingsReader::class)->bool('seo', 'discourage_search_engines'))->toBeTrue()
        ->and(ssCodes($said))->toContain('setting.still-discouraged')->not->toContain('setting.discouraged');
});

it('switches nothing on for a site open to search engines, and says nothing of it', function (): void {
    $said = ssRun($this->source, $this->run, (new OldSite)->options(['blog_public' => '1']));

    expect(app(SettingsReader::class)->bool('seo', 'discourage_search_engines'))->toBeFalse()
        ->and(ssCodes($said))->not->toContain('setting.still-discouraged')->not->toContain('setting.discouraged');
});

it('maps Discussion as I-586 says, the page size only when the old site paged its comments', function (): void {
    ssRun($this->source, $this->run, (new OldSite)->options([
        'default_comment_status' => 'open', 'comment_registration' => '1', 'close_comments_for_old_posts' => '1', 'close_comments_days_old' => '30',
        'thread_comments' => '0', 'thread_comments_depth' => '7', 'page_comments' => '1', 'comments_per_page' => '25',
        'comment_moderation' => '1', 'comment_previously_approved' => '0', 'comment_max_links' => '5',
    ]));
    $settings = app(SettingsReader::class);

    expect($settings->stringList('discussion', 'open_for'))->toContain('post')->not->toContain('page')
        ->and($settings->bool('discussion', 'signed_in_only'))->toBeTrue()
        ->and($settings->int('discussion', 'close_after_days'))->toBe(30)
        ->and($settings->int('discussion', 'thread_depth'))->toBe(1)
        ->and($settings->int('discussion', 'per_page'))->toBe(25)
        ->and($settings->bool('discussion', 'hold_all'))->toBeTrue()
        ->and($settings->bool('discussion', 'approve_returning'))->toBeFalse()
        ->and($settings->int('discussion', 'hold_links'))->toBe(5)
        ->and($settings->string('modules', 'comments'))->toBe('on');

    ssRun($this->source, $this->run, (new OldSite)->options(['page_comments' => '1', 'comments_per_page' => '500', 'default_comment_status' => 'closed']));

    expect(app(SettingsReader::class)->int('discussion', 'per_page'))->toBe(25)
        ->and(app(SettingsReader::class)->stringList('discussion', 'open_for'))->not->toContain('post');
});

it('sets the home page and the posts page from the pages the import made, and says when the home page didn’t come', function (): void {
    $home = addrPublished($this->admin, 'Welcome', 'page');
    $blog = addrPublished($this->admin, 'Blog', 'page');
    ImportRecords::entry($this->source, $this->run, 'post', '2', 'created', ['teme_type' => 'content', 'teme_id' => $home->id]);
    ImportRecords::entry($this->source, $this->run, 'post', '3', 'created', ['teme_type' => 'content', 'teme_id' => $blog->id]);

    ssRun($this->source, $this->run, (new OldSite)->options(['show_on_front' => 'page', 'page_on_front' => '2', 'page_for_posts' => '3']));

    expect(AddressSettings::current()->frontShows)->toBe(AddressSettings::FRONT_PAGE)
        ->and(AddressSettings::current()->frontPageId)->toBe($home->id)
        ->and(AddressSettings::current()->postsPageId)->toBe($blog->id)
        ->and(addrGet('/')->getStatusCode())->toBe(200);

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['show_on_front' => 'page', 'page_on_front' => '99']));

    expect(AddressSettings::current()->frontPageId)->toBe($home->id)
        ->and(ssCodes($said))->toContain('setting.home-page-missing');
});

it('names each sitemap the old site served, by its plugin and the import’s counts', function (?string $plugin, array $counts, array $paths): void {
    expect(SitemapAddresses::for($plugin, $counts, ['category', 'post_tag']))->toBe($paths);
})->with([
    'Yoast SEO' => ['yoast', ['post' => 1500, 'page' => 3, 'author' => 1], ['/post-sitemap.xml', '/post-sitemap2.xml', '/page-sitemap.xml', '/author-sitemap.xml']],
    'Rank Math' => ['rank_math', ['post' => 450, 'category' => 0], ['/post-sitemap1.xml', '/post-sitemap.xml', '/post-sitemap2.xml', '/post-sitemap3.xml', '/category-sitemap.xml']],
    'WordPress itself' => [null, ['post' => 2001, 'post_tag' => 5, 'author' => 1], ['/wp-sitemap-posts-post-1.xml', '/wp-sitemap-posts-post-2.xml', '/wp-sitemap-taxonomies-post_tag-1.xml', '/wp-sitemap-users-1.xml']],
]);

it('sends the old SEO plugin’s sitemaps on to /sitemap.xml (I-1717)', function (): void {
    ssRun($this->source, $this->run, (new OldSite)->options([], 'en_GB', 'yoast'));

    expect(DB::table('redirects')->orderBy('source')->pluck('target', 'source')->all())->toBe([
        'author-sitemap.xml' => '/sitemap.xml',
        'category-sitemap.xml' => '/sitemap.xml',
        'page-sitemap.xml' => '/sitemap.xml',
        'post-sitemap.xml' => '/sitemap.xml',
        'post_tag-sitemap.xml' => '/sitemap.xml',
    ])
        ->and(DB::table('redirects')->distinct()->pluck('origin')->all())->toBe(['import'])
        ->and(addrLocation(addrGet('/post-sitemap.xml')))->toBe('/sitemap.xml');
});

it('keeps a setting a person changed since the last import, and follows the old site elsewhere', function (): void {
    ssRun($this->source, $this->run, new OldSite);
    $version = (int) DB::table('settings')->where('group_key', 'general')->value('version');
    app(UpdateSettings::class)->execute(new UpdateSettingsInput('general', ['site_title' => 'Harbour Notes'], [], [], $version, (string) $this->admin->id));

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['blogname' => 'Renamed', 'blogdescription' => 'A new tagline']));
    $settings = app(SettingsReader::class);

    expect($settings->string('general', 'site_title'))->toBe('Harbour Notes')
        ->and($settings->string('general', 'tagline'))->toBe('A new tagline')
        ->and(collect($said)->firstWhere('code', 'setting.kept-here')?->message)->toBe('Changed here since the last import, so kept as they are: Site title.');
});

it('writes nothing when the person running it may no longer import', function (): void {
    $editor = User::factory()->create()->assignRole('editor');

    expect(fn () => OldSite::walk(app(SiteSettingsStep::class), OldSite::context($this->source, $this->run, $editor), new OldSite))->toThrow(AuthorizationException::class)
        ->and(DB::table('settings_changes')->count())->toBe(0);
});

it('registers the settings at 1000, for every kind of run', function (): void {
    $phase = app(ImportPhases::class)->find('settings');

    expect($phase)->toBeInstanceOf(SiteSettingsStep::class)
        ->and($phase?->order())->toBe(1000)
        ->and($phase?->label())->toBe('Settings')
        ->and($phase?->runsIn(ImportRunKind::CatchUp))->toBeTrue();
});

/**
 * A left-out block recorded against an item's map row, as the content phase writes one.
 */
function ssLeftOut(string $run, string $mapId, string $code, string $name): void
{
    DB::table('import_messages')->insert(['id' => (string) Str::ulid(), 'run_id' => $run, 'map_id' => $mapId, 'level' => 'warning', 'code' => $code, 'message' => 'Left out.', 'context' => json_encode(['name' => $name, 'count' => 1]), 'created_at' => now()]);
}

it('says first, as something to look at before the switch, when the front page came across empty of all but left-out layout', function (): void {
    $home = addrPublished($this->admin, 'Welcome', 'page');
    $map = ImportRecords::entry($this->source, $this->run, 'post', '2', 'created', ['teme_type' => 'content', 'teme_id' => $home->id]);
    DB::table('content_revisions')->where('id', DB::table('contents')->where('id', $home->id)->value('published_revision_id'))->update(['document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph']]])]);

    foreach ([['block.dynamic', 'core/latest-posts'], ['block.dynamic', 'core/query'], ['block.dynamic', 'core/latest-posts'], ['block.contents-list', 'yoast-seo/table-of-contents'], ['block.dynamic', 'core/archives']] as [$code, $name]) {
        ssLeftOut($this->run, $map, $code, $name);
    }

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['show_on_front' => 'page', 'page_on_front' => '2']));
    $empty = array_values(array_filter($said, fn (ImportMessage $message): bool => $message->code === 'setting.front-page-empty'));

    expect(AddressSettings::current()->frontPageId)->toBe($home->id)
        ->and(array_map(fn (ImportMessage $message): array => [$message->level->value, $message->message], $empty))->toBe([[
            'error', 'The front page, Welcome, came across empty: what it showed was made by core/latest-posts, core/query, yoast-seo/table-of-contents and others that Teme can’t bring. Choose to show your latest posts on the home page in Settings › Home page and lists, or add content to Welcome.',
        ]]);

    // Recorded beside the run's other messages, which outnumber it and one an error too, it still comes first on the report.
    foreach (range(1, 3) as $n) {
        ImportRecords::message($this->run, null, 'check.not-found', "/gone-{$n}/ answers not found.", 'error');
    }

    ImportRecords::message($this->run, null, 'media.skipped', 'A file was skipped.', 'warning');
    ImportRecords::message($this->run, null, 'media.skipped', 'A file was skipped.', 'warning');
    ImportRecords::message($this->run, null, $empty[0]->code, $empty[0]->message, 'error');

    expect(app(ImportScreen::class)->report($this->run)['messages'][0]['code'] ?? null)->toBe('setting.front-page-empty');

    // The address check's verdict counts it: a finished run with only this to look at is not ready to switch.
    DB::table('import_runs')->where('id', $this->run)->update(['state' => 'finished', 'phase' => null, 'phase_token' => null, 'ended_at' => now()]);

    expect(app(ImportScreen::class)->report($this->run)['ready'])->toBeFalse();
});

it('says nothing of a front page that has content of its own, or that was empty on the old site too', function (): void {
    $home = addrPublished($this->admin, 'Welcome', 'page');
    $map = ImportRecords::entry($this->source, $this->run, 'post', '2', 'created', ['teme_type' => 'content', 'teme_id' => $home->id]);
    ssLeftOut($this->run, $map, 'block.dynamic', 'core/latest-posts');
    DB::table('content_revisions')->where('id', DB::table('contents')->where('id', $home->id)->value('published_revision_id'))->update(['document' => json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Welcome aboard.']]]]])]);

    expect(ssCodes(ssRun($this->source, $this->run, (new OldSite)->options(['show_on_front' => 'page', 'page_on_front' => '2']))))->not->toContain('setting.front-page-empty');

    DB::table('import_messages')->where('map_id', $map)->delete();
    DB::table('content_revisions')->where('id', DB::table('contents')->where('id', $home->id)->value('published_revision_id'))->update(['document' => json_encode(['type' => 'doc', 'content' => []])]);

    expect(ssCodes(ssRun($this->source, $this->run, (new OldSite)->options(['show_on_front' => 'page', 'page_on_front' => '2']))))->not->toContain('setting.front-page-empty');
});

/**
 * An image the import made of the old site's attachment $id, mapped as the media phase maps one.
 */
function ssPicture(string $source, string $run, User $admin, int $id): string
{
    $media = pageImage($admin, 300, 300);
    ImportRecords::entry($source, $run, 'attachment', (string) $id, 'created', ['teme_type' => 'media', 'teme_id' => $media->id]);

    return $media->id;
}

it('maps the old site’s icon and custom_logo to the media the import made (issue 22)', function (): void {
    $icon = ssPicture($this->source, $this->run, $this->admin, 41);
    $logo = ssPicture($this->source, $this->run, $this->admin, 42);
    $companion = json_decode((string) file_get_contents(base_path('tests/Fixtures/Import/Companion/settings.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($companion['options'])->toHaveKey('custom_logo');

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['site_icon' => '41', 'custom_logo' => '42']));
    $settings = app(SettingsReader::class);

    expect($settings->string('design', 'site_icon'))->toBe($icon)
        ->and($settings->string('design', 'site_logo'))->toBe($logo)
        ->and(ssCodes($said))->not->toContain(SiteSettingsStep::PICTURE_MISSING);
});

it('leaves the logo alone when the companion sends no custom_logo', function (): void {
    $logo = pageImage($this->admin, 300, 300);
    cmSettings(['site_logo' => $logo->id], 'design');

    ssRun($this->source, $this->run, new OldSite);

    expect(app(SettingsReader::class)->string('design', 'site_logo'))->toBe($logo->id);
});

it('fills the default social image from Yoast or Rank Math only while it is empty here (issue 22)', function (string $plugin, string $option): void {
    $picture = ssPicture($this->source, $this->run, $this->admin, 51);

    ssRun($this->source, $this->run, (new OldSite)->options([$option => '51'], 'en_GB', $plugin));

    expect(app(SettingsReader::class)->string(SearchAndSocial::KEY, SocialCards::DEFAULT_IMAGE))->toBe($picture);
})->with([
    'Yoast SEO' => ['yoast', 'og_default_image_id'],
    'Rank Math' => ['rank_math', 'open_graph_image_id'],
]);

it('keeps a default social image chosen here before the import', function (): void {
    $own = pageImage($this->admin, 300, 300);
    cmSettings([SocialCards::DEFAULT_IMAGE => $own->id], SearchAndSocial::KEY);
    ssPicture($this->source, $this->run, $this->admin, 51);

    ssRun($this->source, $this->run, (new OldSite)->options(['og_default_image_id' => '51'], 'en_GB', 'yoast'));

    expect(app(SettingsReader::class)->string(SearchAndSocial::KEY, SocialCards::DEFAULT_IMAGE))->toBe($own->id);
});

it('keeps a logo changed here since the last import', function (): void {
    ssPicture($this->source, $this->run, $this->admin, 42);
    ssRun($this->source, $this->run, (new OldSite)->options(['custom_logo' => '42']));
    $mine = pageImage($this->admin, 300, 300);
    cmSettings(['site_logo' => $mine->id], 'design');

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['custom_logo' => '42']));

    expect(app(SettingsReader::class)->string('design', 'site_logo'))->toBe($mine->id)
        ->and(collect($said)->firstWhere('code', 'setting.kept-here')?->message)->toBe('Changed here since the last import, so kept as they are: Logo.');
});

it('says when the old site’s logo, icon or default social image is a picture the import didn’t bring', function (): void {
    $said = ssRun($this->source, $this->run, (new OldSite)->options(['site_icon' => '61', 'custom_logo' => '62', 'og_default_image_id' => '63'], 'en_GB', 'yoast'));
    $missing = collect($said)->where('code', SiteSettingsStep::PICTURE_MISSING)->pluck('message')->values()->all();

    expect($missing)->toBe([
        'The old site’s icon was a picture the import didn’t bring, so it isn’t set here. Choose one in Settings › Design.',
        'The old site’s logo was a picture the import didn’t bring, so it isn’t set here. Choose one in Settings › Design.',
        'The old site’s default social image was a picture the import didn’t bring, so it isn’t set here. Choose one in Settings › Search and social.',
    ])
        ->and(app(SettingsReader::class)->string('design', 'site_logo'))->toBe('');
});

it('says a file import can’t tell which picture was the logo or icon', function (): void {
    $said = scElevated(function (): array {
        $context = OldSite::context($this->source, $this->run);
        $file = new ImportContext($context->runId, $context->sourceId, $context->kind, $context->actor, null, 0, [], (string) Str::ulid());

        return OldSite::walk(app(SiteSettingsStep::class), $file, new OldSite);
    });

    expect(ssCodes($said))->toBe([SiteSettingsStep::PICTURES_FROM_FILE])
        ->and($said[0]->message)->toBe('An export file doesn’t say which picture was the logo or icon: choose them in Settings › Design.');
});

it('records the file import’s logo and icon line once, however often the step runs again', function (): void {
    [$source, $run, $token] = [$this->source, $this->run, $this->token];

    $walk = fn (): array => scElevated(function () use ($source, $run, $token): array {
        $context = OldSite::context($source, $run);
        $file = new ImportContext($context->runId, $context->sourceId, $context->kind, $context->actor, null, 0, [], (string) Str::ulid());

        return OldSite::walk(app(SiteSettingsStep::class), $file, new OldSite, $token);
    });

    $walk();
    $walk();

    expect(DB::table('import_messages')->where('run_id', $run)->where('code', SiteSettingsStep::PICTURES_FROM_FILE)->count())->toBe(1);
});

it('keeps an icon changed here since the last import', function (): void {
    ssPicture($this->source, $this->run, $this->admin, 41);
    ssRun($this->source, $this->run, (new OldSite)->options(['site_icon' => '41']));
    $mine = pageImage($this->admin, 300, 300);
    cmSettings(['site_icon' => $mine->id], 'design');

    $said = ssRun($this->source, $this->run, (new OldSite)->options(['site_icon' => '41']));

    expect(app(SettingsReader::class)->string('design', 'site_icon'))->toBe($mine->id)
        ->and(collect($said)->firstWhere('code', 'setting.kept-here')?->message)->toBe('Changed here since the last import, so kept as they are: Site icon.');
});
