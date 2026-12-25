<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;

/*
 * A plugin's shortcuts (`contributes.admin`), drawn on its own page: PluginHomesTest.
 */

it('refuses a surface, an icon or an address the first release doesn’t offer', function (array $link, string $words): void {
    $declared = ['surface' => 'tools', 'id' => 'open', 'label' => 'Open Sync', 'to' => 'https://sync.example', ...$link];

    expect(app(ContributionsValidator::class)->errors(['admin' => [$declared]], '1.2.0'))->toBe([$words]);
})->with([
    'a surface' => [['surface' => 'editor.pane'], 'Teme doesn’t offer the editor.pane surface to plugins yet.'],
    'an icon' => [['icon' => 'skull'], 'skull isn’t an icon a plugin can use.'],
    'plain http' => [['to' => 'http://x.example'], 'A link must go to settings or to an https:// address.'],
    'an admin address' => [['to' => '/admin/users'], 'A link must go to settings or to an https:// address.'],
    'settings with a trailing newline' => [['to' => "settings\n"], 'A link must go to settings or to an https:// address.'],
    'an address with a trailing newline' => [['to' => "https://sync.example\n"], 'A link must go to settings or to an https:// address.'],
    'an id with a trailing newline' => [['id' => "open\n"], 'A link’s id must be 2 to 40 lower-case letters, digits and hyphens, starting with a letter.'],
]);
