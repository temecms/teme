<?php

declare(strict_types=1);

use App\Domain\Plugins\Editor\EditorPanels;
use App\Domain\Plugins\Editor\PanelReads;
use App\Domain\Plugins\Editor\PanelValidator;
use App\Domain\Plugins\Operations\Input\RunEditorPanelActionInput;
use App\Domain\Plugins\Operations\RunEditorPanelAction;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Admin\FieldChoice;
use Teme\Contracts\Editor\EditorPanel;
use Teme\Contracts\Editor\EditorPanelContext;
use Teme\Contracts\Editor\HasEditorPanels;
use Teme\Contracts\Editor\PanelView;
use Tests\Fixtures\Plugins\Linkfinder\Linkfinder;
use Tests\Fixtures\Plugins\PluginFixtures;

require_once __DIR__.'/Linkfinder.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    linkfinderEnabled();
    Queue::fake();
    $this->editor = User::factory()->create()->assignRole('editor');
    $this->post = lifecycleDraft($this->editor, 'Pruning roses');

    $this->run = fn (array $values = []): array => app(RunEditorPanelAction::class)->execute(new RunEditorPanelActionInput(
        code: 'linkfinder',
        panel: 'links',
        action: 'pick',
        contentId: $this->post->id,
        revisionId: (string) $this->post->working_revision_id,
        values: $values,
        actorId: (string) $this->editor->id,
    ));

    $this->read = fn (): array => app(PanelReads::class)->read(
        app(EditorPanels::class)->find($this->post, (string) $this->editor->id, 'linkfinder', 'links'),
        $this->post,
        (string) $this->editor->id,
    );
});

afterEach(function (): void {
    Linkfinder::reset();
    PluginFixtures::forget();
});

it('lists the plugin’s options when the panel is read, asked with the action’s id and field key', function (): void {
    $choices = ($this->read)()['choices'];

    expect($choices)->toBe(['pick' => ['choice' => [
        ['value' => 'a', 'label' => 'Alpha'],
        ['value' => 'b', 'label' => 'Beta'],
    ]]])
        ->and(Linkfinder::$choiceAsks)->toBe([['pick', 'choice']]);
});

it('keeps the list to 50 options, each value once, with labels as plain text', function (): void {
    Linkfinder::$choices = fn (): array => [
        ...array_map(fn (int $n): FieldChoice => new FieldChoice("v{$n}", "<b>Item {$n}</b>"), range(1, 60)),
        new FieldChoice('v1', 'Again'),
    ];

    $options = ($this->read)()['choices']['pick']['choice'];

    expect($options)->toHaveCount(50)
        ->and($options[0])->toBe(['value' => 'v1', 'label' => 'Item 1'])
        ->and(array_column($options, 'label'))->not->toContain('Again');
});

it('gives no options when the plugin throws, and the action still runs with the saved value', function (): void {
    Linkfinder::$choices = function (): array {
        throw new RuntimeException('The list is down.');
    };

    expect(($this->read)()['choices'])->toBe(['pick' => ['choice' => null]])
        ->and(($this->run)(['choice' => 'a']))->toHaveKey('job');
});

it('refuses a value the plugin doesn’t offer when the action runs', function (): void {
    expect(fn () => ($this->run)(['choice' => 'zz']))
        ->toThrow(ValidationException::class);
});

it('accepts a value the plugin offers when the action runs', function (): void {
    expect(($this->run)(['choice' => 'b']))->toHaveKey('job');
});

it('accepts the value the plugin saved while its choices can’t be reached', function (): void {
    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(saved: ['choice' => 'b']);
    Linkfinder::$choices = function (): array {
        throw new RuntimeException('The list is down.');
    };

    expect(($this->run)(['choice' => 'b']))->toHaveKey('job');
});

it('refuses a choice the plugin can’t be asked for when its list is down and the value is not the saved one', function (): void {
    Linkfinder::$choices = function (): array {
        throw new RuntimeException('The list is down.');
    };

    expect(fn () => ($this->run)(['choice' => 'b']))
        ->toThrow(ValidationException::class);
});

it('refuses a panel with a plugin-listed select when its EditorPanel doesn’t offer choices', function (): void {
    $plugin = new class implements HasEditorPanels
    {
        public function editorPanels(): array
        {
            return ['links' => new class implements EditorPanel
            {
                public function view(EditorPanelContext $context): PanelView
                {
                    return new PanelView(status: 'Quiet.');
                }

                public function settled(string $suggestionId, bool $used, EditorPanelContext $context): void {}
            }];
        }
    };

    $contributes = ['editorPanels' => [[
        'id' => 'links',
        'actions' => [[
            'id' => 'pick',
            'label' => 'Pick a link',
            'job' => 'find-links',
            'confirm' => null,
            'fields' => [['key' => 'choice', 'type' => 'select', 'label' => 'Which link', 'choices' => 'plugin', 'default' => 'a']],
        ]],
    ]]];

    $errors = app(PanelValidator::class)->startErrors($contributes, [['key' => 'find-links']], $plugin);

    expect(implode(' ', $errors))->toContain('OffersFieldChoices');
});

it('refuses a plugin choices setting on anything but a select, or a select that also has options', function (): void {
    $validator = app(PanelValidator::class);
    $panel = fn (array $field): array => [[
        'id' => 'links',
        'label' => 'Links',
        'description' => '',
        'icon' => 'link',
        'types' => ['post'],
        'permission' => 'suggest',
        'actions' => [[
            'id' => 'pick',
            'label' => 'Pick a link',
            'job' => 'find-links',
            'confirm' => null,
            'fields' => [$field],
        ]],
    ]];

    expect(implode(' ', $validator->errors($panel(['key' => 'choice', 'type' => 'text', 'label' => 'Which', 'choices' => 'plugin']), [], null)))
        ->toContain('Only a select field takes choices')
        ->and(implode(' ', $validator->errors($panel(['key' => 'choice', 'type' => 'select', 'label' => 'Which', 'choices' => 'plugin', 'options' => ['a' => 'Alpha']]), [], null)))
        ->toContain('either its options or');
});

it('shows a saved item by its title, and leaves out an item that is not there', function (): void {
    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(
        saved: ['post' => $this->post->id],
    );

    $titles = ($this->read)()['itemChips'];

    expect($titles['post'])->toBe([['value' => $this->post->id, 'label' => 'Pruning roses']]);

    Linkfinder::$view = fn (EditorPanelContext $context): PanelView => new PanelView(
        saved: ['post' => '01ZZZZZZZZZZZZZZZZZZZZZZZZ'],
    );

    expect(($this->read)()['itemChips']['post'])->toBe([]);
});
