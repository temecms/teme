<?php

declare(strict_types=1);

namespace TemeExamples\FirstPlugin;

use Teme\Contracts\Content\ContentPublished;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;
use Teme\Contracts\Security\SecurityLines;
use Teme\Contracts\Settings\SettingsReader;

/**
 * The handbook's first plugin: listens for a published item and writes one
 * line to the site's security log through the doors it is granted.
 */
final readonly class FirstPlugin implements Plugin
{
    public function __construct(private SettingsReader $settings, private SecurityLines $lines) {}

    public function register(Hooks $hooks): void
    {
        $hooks->on(ContentPublished::class, function (ContentPublished $published): void {
            $site = $this->settings->string('general', 'site_title');
            $this->lines->write('published', $site.' published '.$published->item->id);
        });
    }
}
