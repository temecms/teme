<?php

/**
 * Builds the admin's menu registry with core's fixed entries and the
 * Settings hub. The content types and taxonomies are not registered here:
 * AdminNavigation adds them from their registries on every call. It also
 * shares the shell's `brand` prop, and binds where plugins' Tools links
 * and failed status checks go, and how the outbound door looks a host up
 * (I-3353).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Comments\CommentModeration;
use App\Domain\Comments\Queries\CommentsWaiting;
use App\Domain\Extensions\Queries\PluginUpdatesWaiting;
use App\Domain\Extensions\Queries\ThemeUpdatesWaiting;
use App\Domain\Navigation\NavEntry;
use App\Domain\Navigation\NavigationRegistry;
use App\Domain\Navigation\NavSection;
use App\Domain\Navigation\PluginsHub;
use App\Domain\Navigation\Queries\ShellBrand;
use App\Domain\Navigation\SettingsHub;
use App\Domain\Plugins\Doors\DnsResolver;
use App\Domain\Plugins\Doors\HostResolver;
use App\Domain\Settings\Modules;
use App\Domain\Types\TypeAccess;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

final class NavigationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NavigationRegistry::class);
        $this->app->bind(HostResolver::class, DnsResolver::class);
    }

    public function boot(): void
    {
        $registry = $this->app->make(NavigationRegistry::class);

        $registry->hub('settings', $this->app->make(SettingsHub::class));
        $registry->hub('plugins', $this->app->make(PluginsHub::class));

        // Items appear in the slice that builds them, and only for people who
        // may use them — never as placeholders (I-081).
        $registry->register(new NavEntry('dashboard', 'Home', 'home', NavSection::Home, 100, route: 'dashboard'));

        // Content: what the site holds. Its types and their taxonomies come first (AdminNavigation, 100 on).
        $registry->register(new NavEntry('media', 'Media', 'image', NavSection::Content, 100_000, route: 'media.index', ability: 'media.upload'));
        // Whoever looks after comments, while they're switched on (1.8c's D18).
        $registry->register(new NavEntry('comments', 'Comments', 'message-square', NavSection::Content, 100_100, route: 'comments.index', ability: CommentModeration::LOOK_AFTER, module: Modules::COMMENTS, badge: CommentsWaiting::class));

        // Structure: what the site is made of (issue 1758).
        $registry->register(new NavEntry('types', 'Types', 'shapes', NavSection::Structure, 100, route: 'types.index', ability: TypeAccess::MANAGE));
        $registry->register(new NavEntry('taxonomies', 'Taxonomies', 'tags', NavSection::Structure, 200, route: 'taxonomies.index', ability: TypeAccess::MANAGE));
        $registry->register(new NavEntry('navigation', 'Navigation', 'list-tree', NavSection::Structure, 300, route: 'navigation.index', ability: 'navigation.manage'));
        $registry->register(new NavEntry('regions', 'Regions', 'layout-template', NavSection::Structure, 400, route: 'regions.index', ability: 'regions.manage'));
        $registry->register(new NavEntry('themes', 'Themes', 'brush', NavSection::Structure, 500, route: 'themes.index', ability: 'settings.design.manage', badge: ThemeUpdatesWaiting::class));

        // Manage: how the site is run; Tools (300) comes from ToolsServiceProvider. Every plugin opens from Plugins.
        $registry->register(new NavEntry('plugins', 'Plugins', 'plug', NavSection::Manage, 100, hub: 'plugins', badge: PluginUpdatesWaiting::class));
        $registry->register(new NavEntry('users', 'People', 'users', NavSection::Manage, 200, route: 'users.index', ability: 'users.manage'));
        $registry->register(new NavEntry('settings', 'Settings', 'settings', NavSection::Manage, 400, hub: 'settings'));

        // The shell's mark and its line under the site's name, on every Inertia response, sign-in screens included.
        // Shared as each request finds its route, so a server that clears Inertia's shared props between requests keeps it.
        Event::listen(RouteMatched::class, fn () => Inertia::share('brand', fn (): array => $this->app->make(ShellBrand::class)->forViewer(Auth::check())));
    }
}
