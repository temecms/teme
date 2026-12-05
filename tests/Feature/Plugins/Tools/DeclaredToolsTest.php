<?php

declare(strict_types=1);

use App\Domain\Plugins\Contributions\ContributionsValidator;
use App\Domain\Plugins\Manifest;
use App\Domain\Plugins\Tools\DeclaredTool;
use App\Domain\Plugins\Tools\DeclaredTools;
use App\Domain\Plugins\Tools\ToolSchema;

/**
 * A tool declaration that passes, with $change laid over it.
 *
 * @param  array<string, mixed>  $change
 *
 * @return array<string, mixed>
 */
function declaredTool(array $change = []): array
{
    return [...[
        'id' => 'count-notes',
        'label' => 'Count notes',
        'description' => 'Counts the notes.',
        'effect' => 'read',
        'input' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['text' => ['type' => 'string', 'maxLength' => 10]]],
        'output' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['count' => ['type' => 'integer']], 'required' => ['count']],
    ], ...$change];
}

it('states the tools’ limits and pattern in the schema as the validator does', function (): void {
    $schema = json_decode((string) file_get_contents(base_path('packages/teme-contracts/schema/teme-plugin.schema.json')), true, 512, JSON_THROW_ON_ERROR);
    $tools = $schema['properties']['contributes']['properties']['tools'];

    expect($tools['$comment'])->toBe('@since 1.17.0')
        ->and($tools['maxItems'])->toBe(DeclaredTools::MOST)
        ->and($tools['items']['properties']['id']['pattern'])->toBe(substr(DeclaredTools::ID, 1, -2))
        ->and($tools['items']['properties']['label']['maxLength'])->toBe(DeclaredTools::MOST_LABEL)
        ->and($tools['items']['properties']['description']['maxLength'])->toBe(DeclaredTools::MOST_DESCRIPTION)
        ->and($tools['items']['properties']['effect']['enum'])->toBe(DeclaredTools::EFFECTS)
        ->and($tools['items']['additionalProperties'])->toBeFalse();
});

it('takes tools that are declared well', function (): void {
    expect(DeclaredTools::errors([declaredTool(), declaredTool(['id' => 'add-note', 'effect' => 'write', 'destructive' => true, 'permission' => 'content.create'])], [], ['tools']))->toBe([]);
});

it('refuses tools it can’t use, and says why', function (mixed $tools, string $why, array $contributes = [], array $capabilities = ['tools']): void {
    expect(DeclaredTools::errors($tools, $contributes, $capabilities))->toContain($why);
})->with([
    'none' => [[], 'A plugin declares 1 to 20 tools.'],
    'too many' => [array_map(fn (int $n): array => declaredTool(['id' => 'tool-'.$n]), range(1, 21)), 'A plugin declares 1 to 20 tools.'],
    'no capability' => [[declaredTool()], 'It declares tools, but the plugin doesn’t ask for tools.', [], ['http']],
    'a bad id' => [[declaredTool(['id' => 'Count'])], 'A tool needs an id of 2 to 40 lower-case letters, digits and hyphens, starting with a letter, and no two alike.'],
    'two alike' => [[declaredTool(), declaredTool()], 'A tool needs an id of 2 to 40 lower-case letters, digits and hyphens, starting with a letter, and no two alike.'],
    'a long label' => [[declaredTool(['label' => str_repeat('a', 41)])], 'A tool needs a label of 1 to 40 characters.'],
    'a long description' => [[declaredTool(['description' => str_repeat('a', 301)])], 'A tool needs a description of 1 to 300 characters.'],
    'another effect' => [[declaredTool(['effect' => 'delete'])], 'A tool’s effect is read or write.'],
    'a destructive read' => [[declaredTool(['destructive' => true])], 'Only a write tool can be destructive, and destructive is true or false.'],
    'an unknown permission' => [[declaredTool(['permission' => 'notes'])], 'A tool’s permission must be one the plugin declares, or one of Teme’s own.'],
    'an unknown key' => [[declaredTool(['icon' => 'star'])], 'A tool can’t have icon.'],
    'extra properties allowed' => [[declaredTool(['input' => ['type' => 'object', 'additionalProperties' => true, 'properties' => []]])], 'A tool’s input schema always refuses extra properties, so additionalProperties can only be false.'],
    'a keyword outside the subset' => [[declaredTool(['output' => ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'format' => 'email']]]])], 'output.a can’t have format.'],
    'a minimum over its maximum' => [[declaredTool(['input' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 1]]]])], 'input.n’s minimum is more than its maximum.'],
    'a minLength over its maxLength' => [[declaredTool(['input' => ['type' => 'object', 'properties' => ['s' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 1]]]])], 'input.s’s minLength is more than its maxLength.'],
    'an enum of numbers for text' => [[declaredTool(['input' => ['type' => 'object', 'properties' => ['c' => ['type' => 'string', 'enum' => ['red', 2]]]]])], 'input.c’s enum must hold only values of its type.'],
    'an enum of text for whole numbers' => [[declaredTool(['input' => ['type' => 'object', 'properties' => ['c' => ['type' => 'integer', 'enum' => [1, '2']]]]])], 'input.c’s enum must hold only values of its type.'],
    'a required name it doesn’t list' => [[declaredTool(['input' => ['type' => 'object', 'properties' => [], 'required' => ['text']]])], 'A tool’s input schema may require only properties it names.'],
]);

it('takes a permission the plugin declares itself', function (): void {
    expect(DeclaredTools::errors([declaredTool(['permission' => 'notes'])], ['permissions' => [['id' => 'notes']]], ['tools']))->toBe([]);
});

it('checks the whole manifest’s tools when it reads the manifest', function (): void {
    $errors = app(ContributionsValidator::class)->errors(['tools' => [declaredTool(['effect' => 'delete'])]], '1.0.0', ['tools']);

    expect($errors)->toContain('A tool’s effect is read or write.');
});

it('checks a value against a schema, naming each field it refuses', function (): void {
    $schema = [
        'type' => 'object',
        'properties' => [
            'text' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 5],
            'count' => ['type' => 'integer', 'minimum' => 1],
            'colour' => ['enum' => ['red', 'blue']],
            'tags' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string']],
        ],
        'required' => ['text'],
    ];

    expect(ToolSchema::check($schema, ['text' => 'ok', 'count' => 2, 'colour' => 'red', 'tags' => ['a']], 'input'))->toBe([])
        ->and(ToolSchema::check($schema, ['count' => 0, 'colour' => 'green', 'tags' => ['a', 2], 'more' => true], 'input'))->toBe([
            'input.more' => 'input.more isn’t asked for.',
            'input.text' => 'input.text is required.',
            'input.count' => 'input.count must be at least 1.',
            'input.colour' => 'input.colour must be one of: red, blue.',
            'input.tags.1' => 'input.tags.1 must be text.',
        ])
        ->and(ToolSchema::check($schema, 'text', 'input'))->toBe(['input' => 'input must be an object.']);
});

it('treats a tool whose effect it doesn’t know as one that changes things', function (): void {
    $tools = DeclaredTool::all(new Manifest(['contributes' => ['tools' => [declaredTool(['effect' => 'delete']), declaredTool(['id' => 'reader'])]]]));

    expect(array_map(fn (DeclaredTool $tool): bool => $tool->writes(), $tools))->toBe([true, false]);
});

it('limits text and lists that declare no limit of their own', function (): void {
    $schema = ['type' => 'object', 'properties' => ['text' => ['type' => 'string'], 'tags' => ['type' => 'array', 'items' => ['type' => 'string']]]];

    expect(ToolSchema::check($schema, ['text' => str_repeat('a', ToolSchema::MOST_TEXT), 'tags' => array_fill(0, ToolSchema::MOST_ITEMS, 'a')], 'input'))->toBe([])
        ->and(ToolSchema::check($schema, ['text' => str_repeat('a', 10_001), 'tags' => array_fill(0, 101, 'a')], 'input'))->toBe([
            'input.text' => 'input.text may be at most 10000 characters.',
            'input.tags' => 'input.tags may hold at most 100 items.',
        ]);
});
