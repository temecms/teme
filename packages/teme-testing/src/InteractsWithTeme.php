<?php

/**
 * Everything the kit gives a test, for an author whose test case is their
 * own: people, plugins, themes, content, the outbound fake and single
 * requests, each through the same Operations and doors the admin and a
 * running site use. Laravel calls setUpInteractsWithTeme() before each test.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Ai\AiProviders;
use App\Domain\Comments\Models\Comment;
use App\Domain\Comments\Operations\Input\ModerateCommentInput;
use App\Domain\Comments\Operations\ModerateComment;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\Operations\CreateDraft;
use App\Domain\Contents\Operations\DeleteContentPermanently;
use App\Domain\Contents\Operations\Input\ContentActionInput;
use App\Domain\Contents\Operations\Input\CreateDraftInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\RestoreContent;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Contents\Operations\TrashContent;
use App\Domain\Contents\Operations\UnpublishContent;
use App\Domain\Demo\SiteBuilder;
use App\Domain\Design\ThemeSettings;
use App\Domain\Hooks\Payloads;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Operations\Input\UploadMediaInput;
use App\Domain\Media\Operations\UploadMedia;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Settings\SettingsRegistry;
use App\Domain\Themes\DesignSettingsGroup;
use App\Domain\Themes\ThemeRegistry;
use App\Domain\Updates\TemeVersion;
use App\Domain\Users\Operations\AcceptInvitation;
use App\Domain\Users\Operations\Input\AcceptInvitationInput;
use App\Domain\Users\Operations\Input\InviteUserInput;
use App\Domain\Users\Operations\Input\SetUpSiteInput;
use App\Domain\Users\Operations\Input\UpdateProfileInput;
use App\Domain\Users\Operations\InviteUser;
use App\Domain\Users\Operations\SetUpSite;
use App\Domain\Users\Operations\UpdateProfile;
use App\Domain\Users\Roles;
use App\Domain\Users\SetupCode;
use Closure;
use Database\Seeders\RoleSeeder;
use DateTimeInterface;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Media\MediaRef;

trait InteractsWithTeme
{
    /** The password every person the kit makes signs in with. */
    private string $temePassword = 'kit-password-for-tests-only-48';

    /** The administrator who set the site up, made with the first person. */
    private ?Person $temeOwner = null;

    /** Whether a test was already handed the owner as its administrator. */
    private bool $temeOwnerGiven = false;

    /** The editor content is written as when no one is named. */
    private ?Person $temeEditor = null;

    /** How many people the kit has made, for their names. */
    private int $temePeople = 0;

    private ?FakeOutbound $temeOutbound = null;

    private ?FakeAi $temeAi = null;

    /**
     * Readies the site for a test: the roles, the Teme version the checkout's
     * contracts offer, outbound lookups that never leave the machine, and the
     * classes of the plugin the test file is in, so a plain class can be
     * tested without enabling the plugin.
     */
    protected function setUpInteractsWithTeme(): void
    {
        $folder = PluginClasses::folderOf($this->temeTestFile());

        if ($folder !== null) {
            PluginClasses::load($folder);
        }

        $this->seed(RoleSeeder::class);

        if (config('teme.version') === TemeVersion::UNTAGGED) {
            config(['teme.version' => ContractsVersion::highest()]);
        }

        app()->instance(HostResolver::class, new PublicResolver);
        app(PluginRegistry::class)->flush();
    }

    /**
     * Returns a new person with this role, one of those Teme's roles name:
     * the first person made sets the site up as its administrator.
     */
    public function person(string $role = 'editor'): Person
    {
        if (! in_array($role, array_keys(Roles::LABELS), true)) {
            Assert::fail("Teme has no role named \"{$role}\".");
        }

        $owner = $this->temeOwner ??= $this->temeSetUpSite();

        if ($role === Roles::ADMINISTRATOR && ! $this->temeOwnerGiven) {
            $this->temeOwnerGiven = true;

            return $owner;
        }

        [$name, $email] = $this->temeNextName();

        return $this->temeInvite($owner, $role, $name, $email);
    }

    /**
     * Runs these addresses many times through this one booted application,
     * as a worker serves requests one after another: person A, person B and
     * an anonymous reader take turns, $warmUp requests first, then
     * $requests more. Fails the test, naming the check and the address,
     * when an answer shows one person another's name, email or a marker in
     * A's data, or when, after the run, a running plugin's properties, a
     * static of a class a plugin loaded, Laravel's shared configuration,
     * bindings or listeners, or the memory in use (by $memory bytes or
     * more) isn't what it was after the warm-up. Before any request runs,
     * each running plugin's own code is read by the worker-safety scan Teme
     * runs when a plugin is enabled, and the first finding fails the test
     * with its file, line and sentence; pass $scan as false to run only
     * the requests.
     *
     * @param  list<string>  $paths
     *
     * @since 1.18.0
     */
    public function assertWorkerSafe(array $paths, int $requests = 200, int $warmUp = 10, int $memory = 1_048_576, bool $scan = true): void
    {
        if ($scan) {
            $this->temeScanRunningPlugins();
        }

        $owner = $this->temeOwner ??= $this->temeSetUpSite();
        $tag = bin2hex(random_bytes(4));
        $first = $this->temeInvite($owner, Roles::ADMINISTRATOR, 'Alder Worker '.$tag, 'alder.'.$tag.'@example.com');
        $second = $this->temeInvite($owner, Roles::ADMINISTRATOR, 'Birch Worker '.$tag, 'birch.'.$tag.'@example.com');
        $marker = 'worker-marker-'.bin2hex(random_bytes(8));

        // Planted in A's own data: their bio, shown only under articles A writes, and A writes none.
        (new Acting)->as($first, fn (): mixed => app(UpdateProfile::class)->execute(
            new UpdateProfileInput((string) $first->id, $first->name, $first->email, (string) $first->id, bio: $marker),
        ), 'Writing the marker into '.$first->name.'\'s profile');

        (new WorkerRun($first, $second, $marker))->run($paths, $requests, $warmUp, $memory);
        $this->addToAssertionCount(1);
    }

    /**
     * Reads each running plugin's own files with the worker-safety scan
     * (issue 946), as enabling a plugin that declares itself safe does, and
     * fails the test on the first finding.
     */
    private function temeScanRunningPlugins(): void
    {
        $registry = app(PluginRegistry::class);

        foreach (array_keys(app(LoadedPlugins::class)->running()) as $name) {
            $found = $registry->find($name);

            if ($found === null) {
                continue;
            }

            $findings = $registry->freshWithWorkerScan($found)[1]->findings;

            if ($findings !== []) {
                $more = count($findings) > 1 ? ' (and '.(count($findings) - 1).' more)' : '';

                Assert::fail("assertWorkerSafe() found a worker-safety rule broken in {$name}, before any request ran:\n- the code scan: {$findings[0]->file}, line {$findings[0]->line}. {$findings[0]->sentence}{$more}");
            }
        }
    }

    /**
     * A new person with this name, email and role, invited by the owner
     * through InviteUser and joined through AcceptInvitation.
     */
    private function temeInvite(Person $owner, string $role, string $name, string $email): Person
    {
        return $this->temeWithoutBreachCheck(function () use ($owner, $name, $email, $role): Person {
            /** @var array{userId: int, token: string} $invited */
            $invited = (new Acting)->as($owner, fn (): array => app(InviteUser::class)->execute(new InviteUserInput($name, $email, $role, (string) $owner->id, deliver: false)), 'Inviting '.$name);

            app(AcceptInvitation::class)->execute(new AcceptInvitationInput($email, $invited['token'], $this->temePassword, $this->temePassword));

            return new Person($invited['userId'], $name, $email, $role);
        });
    }

    /**
     * Returns the plugin in this folder (one holding teme-plugin.json, added
     * to the folders Teme looks in) or with this Composer name, as Composer
     * installed it. Fails the test with what is wrong when there is none or
     * it can't be used.
     */
    public function plugin(string $nameOrFolder): PluginUnderTest
    {
        $registry = app(PluginRegistry::class);
        $folder = is_file($nameOrFolder.'/teme-plugin.json') ? (string) realpath($nameOrFolder) : null;

        if ($folder !== null) {
            $paths = config('teme.plugin_paths');
            $paths = is_array($paths) ? $paths : [];
            config(['teme.plugin_paths' => array_values(array_unique([...$paths, $folder])), 'teme.plugin_cache' => '']);
            $registry->flush();
        }

        $found = null;

        foreach ($registry->all() as $key => $plugin) {
            if ($folder === null ? $key === $nameOrFolder : realpath($plugin->path) === $folder) {
                $found = $plugin;
            }
        }

        if ($found === null) {
            Assert::fail("No plugin is named \"{$nameOrFolder}\", and no folder there holds a teme-plugin.json.");
        }

        if (! $found->usable()) {
            Assert::fail("{$found->name} can't be used: ".implode(' ', $found->problems ?: ['it has no teme-plugin.json.']));
        }

        return new PluginUnderTest($found->name, $found->code, new Acting, fn (): Person => $this->person(Roles::ADMINISTRATOR));
    }

    /**
     * Returns a new draft with this title and an empty body, written through
     * CreateDraft, as an editor unless someone is named.
     */
    public function draft(string $title, string $type = 'post', ?Person $by = null): ItemRef
    {
        $by ??= $this->temeEditor();

        /** @var Content $content */
        $content = (new Acting)->as($by, fn (): Content => app(CreateDraft::class)->execute(new CreateDraftInput(
            type: $type,
            title: $title,
            document: ['type' => 'doc', 'content' => []],
            fields: [],
            actorId: (string) $by->id,
        )), 'Writing the draft "'.$title.'"');

        return Payloads::item($content);
    }

    /**
     * Returns the item published through PublishRevision, with its address:
     * the draft named, or a new one with this title. A new item may carry
     * $options, each made through the same Operations as the admin: `author`
     * (the Person who writes it, $by when absent), `category` (a name, or a
     * list of names; a category the site has is reused), `tags` (names),
     * `body` (paragraphs), `headings` (each set before a paragraph after
     * the first), `image` (true for a picture the kit draws, or the path of
     * a file, featured on the item), `excerpt`, `sticky`, `at` (the
     * publication date), `comments` (texts, each approved) and `cards` (a
     * plugin's cards after the paragraphs, each its key, such as
     * `listing-cards:listing`, and the `values` of its fields, checked as the
     * editor checks them). Options on a draft that already exists fail the
     * test: it has been written.
     *
     * @param  array{author?: Person, category?: string|list<string>, tags?: list<string>, body?: list<string>, headings?: list<string>, image?: bool|string, excerpt?: string, sticky?: bool, at?: string, comments?: list<string>, cards?: list<array{card: string, values?: array<string, mixed>}>}  $options
     */
    public function publish(string|ItemRef $titleOrItem, string $type = 'post', ?Person $by = null, array $options = []): ItemRef
    {
        $by = ($options['author'] ?? null) ?? $by ?? $this->temeEditor();

        if ($options !== [] && $titleOrItem instanceof ItemRef) {
            Assert::fail('publish() takes options only for a new item: "'.$titleOrItem->title.'" is already written.');
        }

        if ($options !== []) {
            return $this->temePublishWith((string) $titleOrItem, $type, $by, $options);
        }

        $item = $titleOrItem instanceof ItemRef ? $titleOrItem : $this->draft($titleOrItem, $type, $by);
        $content = Content::query()->findOrFail($item->id);

        (new Acting)->as($by, fn (): mixed => app(PublishRevision::class)->execute(
            new PublishRevisionInput($content->id, (string) $content->working_revision_id, (string) $by->id),
        ), 'Publishing "'.$item->title.'"');

        return Payloads::item($content->refresh());
    }

    /**
     * A new item written and published with these options, as this person; its comments are approved by an
     * administrator.
     *
     * @param  array<string, mixed>  $options
     */
    private function temePublishWith(string $title, string $type, Person $by, array $options): ItemRef
    {
        $build = [
            'by' => (string) $by->id,
            'category' => $options['category'] ?? [],
            'tags' => $options['tags'] ?? [],
            'body' => $options['body'] ?? [],
            'headings' => $options['headings'] ?? [],
            'excerpt' => $options['excerpt'] ?? '',
            'sticky' => $options['sticky'] ?? false,
            'cards' => array_map(fn (array $card): array => ['type' => 'plugin-card', 'attrs' => ['id' => (string) Str::ulid(), 'card' => $card['card'], 'values' => $card['values'] ?? []]], $options['cards'] ?? []),
        ];

        if (isset($options['at'])) {
            $build['at'] = $options['at'];
        }

        /** @var Content $content */
        $content = (new Acting)->as($by, function () use ($title, $type, $build, $options, $by): Content {
            $site = new SiteBuilder((string) $by->id);
            $image = $options['image'] ?? false;

            if ($image !== false) {
                $build['image'] = $site->picture($title.'.jpg', crc32($title), is_string($image) ? $image : null);
            }

            return $site->article($title, $type, $build);
        }, 'Publishing "'.$title.'"');

        $comments = $options['comments'] ?? [];

        if ($comments !== []) {
            $administrator = $this->person(Roles::ADMINISTRATOR);

            (new Acting)->as($administrator, function () use ($content, $comments, $administrator): mixed {
                $site = new SiteBuilder((string) $administrator->id);

                foreach ($comments as $number => $text) {
                    $site->comment($content, $text, 'Reader '.($number + 1));
                }

                return null;
            }, 'Commenting on "'.$title.'"');
        }

        return Payloads::item($content->refresh());
    }

    /**
     * Returns the item taken back to a draft through UnpublishContent, with no address.
     */
    public function unpublish(ItemRef $item, ?Person $by = null): ItemRef
    {
        $by ??= $this->temeEditor();

        (new Acting)->as($by, fn (): mixed => app(UnpublishContent::class)->execute(new ContentActionInput($item->id, (string) $by->id)), 'Unpublishing "'.$item->title.'"');

        return Payloads::item(Content::query()->findOrFail($item->id));
    }

    /**
     * Returns the item moved to the trash through TrashContent, with no address.
     */
    public function trash(ItemRef $item, ?Person $by = null): ItemRef
    {
        $by ??= $this->temeEditor();

        (new Acting)->as($by, fn (): mixed => app(TrashContent::class)->execute(new ContentActionInput($item->id, (string) $by->id)), 'Trashing "'.$item->title.'"');

        return Payloads::item(Content::withTrashed()->findOrFail($item->id));
    }

    /**
     * Returns the item taken out of the trash through RestoreContent, as it was before.
     *
     * @since 2.12.0
     */
    public function restore(ItemRef $item, ?Person $by = null): ItemRef
    {
        $by ??= $this->temeEditor();

        (new Acting)->as($by, fn (): mixed => app(RestoreContent::class)->execute(new ContentActionInput($item->id, (string) $by->id)), 'Restoring "'.$item->title.'"');

        return Payloads::item(Content::query()->findOrFail($item->id));
    }

    /**
     * Deletes the item for good through DeleteContentPermanently, moving it to the trash first when it isn't there.
     *
     * @since 2.12.0
     */
    public function deleteForGood(ItemRef $item, ?Person $by = null): void
    {
        $by ??= $this->temeEditor();

        if (Content::query()->whereKey($item->id)->exists()) {
            $this->trash($item, $by);
        }

        (new Acting)->as($by, fn (): mixed => app(DeleteContentPermanently::class)->execute(new ContentActionInput($item->id, (string) $by->id)), 'Deleting "'.$item->title.'"');
    }

    /**
     * Returns the item with its latest draft set to go live at this time, through SchedulePublication.
     *
     * @since 2.12.0
     */
    public function schedule(ItemRef $item, DateTimeInterface $at, ?Person $by = null): ItemRef
    {
        $by ??= $this->temeEditor();
        $content = Content::query()->findOrFail($item->id);
        $action = $content->status === 'published' ? 'update' : 'publish';

        (new Acting)->as($by, fn (): mixed => app(SchedulePublication::class)->execute(
            new SchedulePublicationInput($content->id, (string) $content->working_revision_id, $action, $at->format(DateTimeInterface::ATOM), (string) $by->id),
        ), 'Scheduling "'.$item->title.'"');

        return Payloads::item($content->refresh());
    }

    /**
     * Returns a file added to the library through UploadMedia: the one at $path, or a small picture the kit draws.
     *
     * @since 2.12.0
     */
    public function upload(string $filename = 'Picture.png', ?string $path = null, ?Person $by = null): MediaRef
    {
        $by ??= $this->temeEditor();
        $drawn = null;

        if ($path === null) {
            // A colour of its own, so a second picture is never refused as the first one again.
            $image = imagecreatetruecolor(64, 48);
            imagefill($image, 0, 0, (int) imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
            imagesetpixel($image, random_int(0, 63), random_int(0, 47), (int) imagecolorallocate($image, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
            $drawn = (string) tempnam(sys_get_temp_dir(), 'teme-kit');
            imagepng($image, $drawn);
        }

        try {
            /** @var Media $media */
            $media = (new Acting)->as($by, fn (): mixed => app(UploadMedia::class)->execute(new UploadMediaInput($path ?? $drawn, $filename, (string) $by->id)), 'Uploading "'.$filename.'"');
        } finally {
            if ($drawn !== null) {
                unlink($drawn);
            }
        }

        return Payloads::media($media);
    }

    /**
     * Leaves a visitor's comment on the item, approved by an administrator, and returns its ID: CommentStatusChanged
     * is sent as it arrives and again when it is approved, unless it is approved at once.
     *
     * @since 2.12.0
     */
    public function comment(ItemRef $item, string $text = 'A comment.', ?string $name = null): string
    {
        $by = $this->person('administrator');

        /** @var Comment $comment */
        $comment = (new Acting)->as($by, fn (): mixed => (new SiteBuilder((string) $by->id))->comment(Content::query()->findOrFail($item->id), $text, $name), 'Commenting on "'.$item->title.'"');

        return (string) $comment->id;
    }

    /**
     * Moves a comment to `approved`, `pending`, `spam` or `trash`, through ModerateComment.
     *
     * @since 2.12.0
     */
    public function moderate(string $commentId, string $to, ?Person $by = null): void
    {
        $by ??= $this->temeEditor();

        (new Acting)->as($by, fn (): mixed => app(ModerateComment::class)->execute(new ModerateCommentInput($commentId, $to, (string) $by->id)), 'Moderating a comment');
    }

    /**
     * Returns the fake that answers what plugins send through their outbound
     * door from now on, and records it.
     */
    public function outbound(): FakeOutbound
    {
        return $this->temeOutbound ??= new FakeOutbound;
    }

    /**
     * Returns the fake that answers what plugins ask the site's AI from now
     * on, and records it. AI is switched on for the site; a task has a model
     * once it is given an answer.
     *
     * @since 4.9.1
     */
    public function ai(): FakeAi
    {
        if ($this->temeAi === null) {
            $this->temeAi = new FakeAi(new Acting, fn (): Person => $this->temeOwner ??= $this->temeSetUpSite());
            config(['teme.ai.enabled' => true]);
            app()->instance(FakeAi::class, $this->temeAi);
            app()->tag([FakeAi::class], AiProviders::TAG);
        }

        return $this->temeAi;
    }

    /**
     * Returns the site's answer to one request for this exact path, the
     * trailing slash kept, through the HTTP kernel as a visitor's would be.
     *
     * @param  array<string, string>  $headers
     *
     * @return TestResponse<Response>
     */
    public function fetch(string $path, string $method = 'GET', array $headers = [], string $body = ''): TestResponse
    {
        $request = Request::create($path, strtoupper($method), content: $body);

        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        return TestResponse::fromBaseResponse(app(HttpKernel::class)->handle($request), $request);
    }

    /**
     * Returns the theme in this folder (one holding teme-theme.json, added to
     * the folders Teme looks in) or with this code. Fails the test when there
     * is none.
     */
    public function theme(string $codeOrFolder): ThemeUnderTest
    {
        $themes = app(ThemeRegistry::class);
        $folder = is_file($codeOrFolder.'/teme-theme.json') ? (string) realpath($codeOrFolder) : null;

        if ($folder !== null) {
            $paths = config('teme.theme_paths');
            $paths = is_array($paths) ? $paths : [];
            config(['teme.theme_paths' => array_values(array_unique([...$paths, $folder]))]);
            $themes->flush();
            DesignSettingsGroup::register(app(SettingsRegistry::class), $themes);
            app(ThemeSettings::class)->register($themes);
        }

        $code = null;

        foreach ($themes->all() as $theme) {
            if ($folder === null ? $theme->code === $codeOrFolder : realpath($theme->path) === $folder) {
                $code = $theme->code;
            }
        }

        if ($code === null) {
            Assert::fail("No theme has the code \"{$codeOrFolder}\", and no folder there holds a teme-theme.json.");
        }

        return new ThemeUnderTest($code, new Acting, fn (): Person => $this->person(Roles::ADMINISTRATOR));
    }

    /**
     * The file this test is written in: Pest's own for a Pest test, whose
     * class is made from it, else the class's.
     */
    private function temeTestFile(): string
    {
        $class = new ReflectionClass($this);

        if ($class->hasProperty('__filename')) {
            $file = $class->getStaticPropertyValue('__filename');

            if (is_string($file)) {
                return $file;
            }
        }

        return (string) $class->getFileName();
    }

    /**
     * The editor content is written as when no one is named, made the first time.
     */
    private function temeEditor(): Person
    {
        return $this->temeEditor ??= $this->person('editor');
    }

    /**
     * The site set up through SetUpSite with its own setup code, as the first
     * page a new site shows; its administrator.
     */
    private function temeSetUpSite(): Person
    {
        [$name, $email] = $this->temeNextName();

        return $this->temeWithoutBreachCheck(function () use ($name, $email): Person {
            /** @var array{userId: int} $made */
            $made = app(SetUpSite::class)->execute(new SetUpSiteInput(
                app(SetupCode::class)->forThisSite(), 'A Teme site', 'UTC', $name, $email, $this->temePassword, $this->temePassword,
            ));

            return new Person($made['userId'], $name, $email, Roles::ADMINISTRATOR);
        });
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function temeNextName(): array
    {
        $this->temePeople++;

        return ['Person '.$this->temePeople, 'person'.$this->temePeople.'@example.com'];
    }

    /**
     * Runs $step with the breached-password check answering "not breached",
     * so making a person sends nothing to Have I Been Pwned.
     *
     * @template T
     *
     * @param  Closure(): T  $step
     *
     * @return T
     */
    private function temeWithoutBreachCheck(Closure $step): mixed
    {
        $verifier = app(UncompromisedVerifier::class);
        app()->instance(UncompromisedVerifier::class, new NotBreached);

        try {
            return $step();
        } finally {
            app()->instance(UncompromisedVerifier::class, $verifier);
        }
    }
}
