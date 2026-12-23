<?php

declare(strict_types=1);

use Teme\Testing\PluginClasses;

it('finds the plugin a test file is in, and none for a file in no plugin', function (): void {
    $plugin = base_path('docs/guides/developers/examples/plugins/first-plugin');

    expect(PluginClasses::folderOf($plugin.'/tests/FirstPluginTest.php'))->toBe($plugin)
        ->and(PluginClasses::folderOf(__FILE__))->toBeNull();
});

it('loads a plugin’s classes before anything enables it (issue 684)', function (): void {
    $folder = sys_get_temp_dir().'/teme-kit-'.bin2hex(random_bytes(4));
    mkdir($folder.'/src', recursive: true);
    file_put_contents($folder.'/composer.json', json_encode(['autoload' => ['psr-4' => ['KitClasses\\Plain\\' => 'src/']]]));
    file_put_contents($folder.'/src/Slug.php', '<?php namespace KitClasses\\Plain; final class Slug { public const string SAYS = "loaded"; }');

    try {
        expect(class_exists('KitClasses\\Plain\\Slug'))->toBeFalse();
        PluginClasses::load($folder);
        expect(constant('KitClasses\\Plain\\Slug::SAYS'))->toBe('loaded');
    } finally {
        unlink($folder.'/src/Slug.php');
        unlink($folder.'/composer.json');
        rmdir($folder.'/src');
        rmdir($folder);
    }
});
