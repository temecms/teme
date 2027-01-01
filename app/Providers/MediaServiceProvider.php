<?php

/**
 * Wires media: the image engine on the configured driver, the media policy,
 * and the Media settings group.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Jobs\JobKinds;
use App\Domain\Media\Images\ImageEngine;
use App\Domain\Media\Images\InterventionImageEngine;
use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\MediaRegenerationJobKind;
use App\Domain\Media\Models\Media;
use App\Domain\Media\PictureHosts;
use App\Domain\Media\Policies\MediaPolicy;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsGroup;
use Teme\Contracts\Settings\SettingsRegistrar;

final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImageEngine::class, fn (): ImageEngine => new InterventionImageEngine((string) config('media.image_driver', 'gd')));
    }

    public function boot(): void
    {
        Gate::policy(Media::class, MediaPolicy::class);

        // php artisan dev starts the long queue's worker beside the default one.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('queue:listen database-long --queue=long --tries=1 --timeout=0', 'queue-long');
        }

        $this->app->tag([MediaRegenerationJobKind::class], JobKinds::TAG);

        $this->app->make(SettingsRegistrar::class)->group(new SettingsGroup(
            key: 'media',
            label: 'Uploads and images',
            description: 'Limits on the files people can upload, and the image widths Teme makes.',
            section: 'media',
            ability: 'settings.media.manage',
            settings: [
                Setting::number('max_upload_mb', 'Largest upload', 'The biggest file, in megabytes, anyone can upload. Your server’s own upload limit must be at least this large.', '0.1.0')
                    ->default(64)->min(1)->max(2048)->unit('MB')->required(),
                Setting::number('max_megapixels', 'Largest image', 'The most megapixels an uploaded image may have. It stops a small file that would expand to gigabytes in memory.', '0.1.0')
                    ->default(50)->min(1)->max(200)->unit('megapixels')->required(),
                Setting::boolean('words_from_name', 'Start a new picture’s title and alt text from its file name', 'So harbour-at-dawn-1024x768.jpg becomes “Harbour at dawn”. Check the words: a file’s name may not say what the picture shows, and Teme no longer lists that picture as missing alt text. A name with no words, such as IMG_2041, fills in nothing.', '5.0.0')
                    ->default(false),
                Setting::textarea(PictureHosts::SETTING, 'Sites whose pictures stay where they are', 'When an app or an assistant sends an article, Teme copies its pictures from other sites into Media. Name a site here, one on each line, such as images.example.com, and its pictures are shown from there instead.', '5.0.0')
                    ->maxLength(2000),
                Setting::select('copy_format', 'Copies in', 'The format of the smaller copies Teme makes of each image. Changing it affects new copies only; use Regenerate copies, below, to remake the ones that exist.', '1.20.1', MediaCopyFormat::choices())
                    ->default(MediaCopyFormat::WEBP)->required(),
                Setting::number('import_downloads', 'Files fetched at once in an import', 'The most media files an import from an export file downloads at the same time. It goes only as fast as the queue workers allow: each worker fetches one file, so set the server’s workers to match. The old site gets that many requests at once.', '1.5.0')
                    ->default(4)->min(1)->max(8)->unit('files')->required(),
            ],
            since: '0.1.0',
        ));
    }
}
