<?php

/**
 * What a plugin's manifest may say about editorial stages, contributes.statuses,
 * and the capability and import map that go with it (issue 972).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\ManifestValidator;
use App\Domain\Plugins\Stages\StageDeclarations;
use Teme\Contracts\Plugins\Capability;
use Tests\Fixtures\Plugins\PluginFixtures;

beforeEach(function (): void {
    $this->validator = app(ContributionsValidator::class);
    $this->stage = fn (array $changes = []): array => array_replace(['key' => 'pitch', 'label' => 'Pitch', 'tone' => 'info', 'order' => 10], $changes);
    $this->errors = fn (array $stages, array $permissions = []): array => $this->validator->errors(
        ['statuses' => $stages, ...($permissions === [] ? [] : ['permissions' => $permissions])],
        '1.0.0',
        [Capability::ContentStatuses->value],
    );
});

it('accepts stages with a key, a label, a tone, an order and a permission of the plugin’s own', function (): void {
    $permissions = [['id' => 'move', 'label' => 'Move drafts', 'roles' => ['editor']]];

    expect(($this->errors)([($this->stage)(['permission' => 'move']), ($this->stage)(['key' => 'later', 'label' => 'Later'])], $permissions))->toBe([]);
});

it('refuses stages when the plugin does not ask for content.statuses', function (): void {
    expect($this->validator->errors(['statuses' => [($this->stage)()]], '1.0.0', [Capability::ContentRead->value]))
        ->toBe(['It declares stages, but the plugin doesn’t ask for content.statuses.']);
});

it('refuses more than twelve stages, two with one key, and a key that is not lower-case words', function (): void {
    $many = array_map(fn (int $n): array => ($this->stage)(['key' => "stage-{$n}"]), range(1, 13));

    expect(($this->errors)($many))->toBe(['A plugin can add at most 12 stages.'])
        ->and(($this->errors)([($this->stage)(), ($this->stage)()]))->toBe(['Two stages can’t share the key pitch.'])
        ->and(($this->errors)([($this->stage)(['key' => 'Pitch'])]))->toContain('A stage’s key must be 2 to 32 lower-case letters, digits and hyphens, starting with a letter.')
        ->and(($this->errors)([($this->stage)(['key' => 'a'])]))->toContain('A stage’s key must be 2 to 32 lower-case letters, digits and hyphens, starting with a letter.');
});

it('refuses a tone, an order and a permission it does not know, and a key it cannot have', function (): void {
    expect(($this->errors)([($this->stage)(['tone' => 'danger'])]))->toContain('A stage’s tone must be neutral, info or warn.')
        ->and(($this->errors)([($this->stage)(['order' => -1])]))->toContain('A stage’s order must be a whole number from 0 to 10000.')
        ->and(($this->errors)([($this->stage)(['permission' => 'nope'])]))->toContain('A stage’s permission must be the id of one of the plugin’s own permissions.')
        ->and(($this->errors)([($this->stage)(['colour' => 'red'])]))->toContain('A stage can’t have colour.')
        ->and(($this->errors)([($this->stage)(['label' => ''])]))->toContain('A stage’s label must be 1 to 40 characters.');
});

it('reads the declared stages in their order, with a default tone', function (): void {
    $manifest = new Manifest(['contributes' => ['statuses' => [
        ['key' => 'later', 'label' => 'Later', 'order' => 30],
        ['key' => 'pitch', 'label' => 'Pitch', 'tone' => 'info', 'order' => 10, 'permission' => 'move'],
    ]]]);

    expect(StageDeclarations::declared($manifest))->toBe([
        ['key' => 'pitch', 'label' => 'Pitch', 'tone' => 'info', 'order' => 10, 'permission' => 'move'],
        ['key' => 'later', 'label' => 'Later', 'tone' => 'neutral', 'order' => 30, 'permission' => null],
    ]);
});

it('keeps only import statuses that name a declared stage', function (): void {
    $manifest = new Manifest(['contributes' => ['statuses' => [['key' => 'pitch', 'label' => 'Pitch']]], 'imports' => ['importer' => 'A\\B', 'statuses' => ['pitch' => 'pitch', 'later' => 'later']]]);

    expect(StageDeclarations::importMap($manifest))->toBe(['pitch' => 'pitch']);
});

it('refuses a plugin whose code and a stage key come to more than 64 characters stored', function (): void {
    $manifest = new Manifest(['code' => str_repeat('a', 40), 'contributes' => ['statuses' => [['key' => str_repeat('b', 30), 'label' => 'Long']]]]);

    expect(StageDeclarations::lengthErrors($manifest))->toHaveCount(1)
        ->and(StageDeclarations::lengthErrors(new Manifest(['code' => 'pitchdesk', 'contributes' => ['statuses' => [['key' => 'pitch', 'label' => 'Pitch']]]])))->toBe([]);
});

it('states the stage limits as the schema does', function (): void {
    $schema = json_decode((string) file_get_contents(base_path('packages/teme-contracts/schema/teme-plugin.schema.json')), true, 512, JSON_THROW_ON_ERROR);
    $statuses = $schema['properties']['contributes']['properties']['statuses'];
    $between = fn (string $pattern): string => substr($pattern, 1, -2);

    expect($statuses['maxItems'])->toBe(StageDeclarations::MOST)
        ->and($statuses['items']['properties']['key']['pattern'])->toBe($between(StageDeclarations::KEY))
        ->and($statuses['items']['properties']['tone']['enum'])->toBe(StageDeclarations::TONES)
        ->and($statuses['items']['properties']['label']['maxLength'])->toBe(StageDeclarations::LABEL)
        ->and($schema['properties']['capabilities']['items']['enum'])->toContain('content.statuses');
});

it('accepts the fixture’s manifest, with its import map, and refuses a map naming no stage', function (): void {
    PluginFixtures::use('pitchdesk');
    $manifest = json_decode((string) file_get_contents(base_path('tests/Fixtures/plugins/pitchdesk/teme-plugin.json')), true, 512, JSON_THROW_ON_ERROR);
    $errors = fn (array $manifest): array => app(ManifestValidator::class)->errors($manifest, PluginFixtures::path('pitchdesk'), PluginFixtures::composer('pitchdesk'));

    expect($errors($manifest))->toBe([]);

    $manifest['imports']['statuses'] = ['pitch' => 'nowhere'];

    expect($errors($manifest))->toContain('imports.statuses "pitch" must name a stage the plugin declares under contributes.statuses.');
});
