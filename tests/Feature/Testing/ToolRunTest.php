<?php

declare(strict_types=1);

use App\Domain\Contents\Models\Content;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Teme\Contracts\Tools\ToolRefused;
use Teme\Testing\InteractsWithTeme;
use Tests\Fixtures\Plugins\PluginFixtures;
use Tests\Fixtures\Plugins\Toolbox\Toolbox;

uses(RefreshDatabase::class, InteractsWithTeme::class);

foreach (glob(dirname(__DIR__, 2).'/Fixtures/plugins/toolbox/src/*.php') ?: [] as $file) {
    require_once $file;
}

beforeEach(function (): void {
    config(['teme.version' => PluginFixtures::TEME]);
    Toolbox::reset();
    Schema::create('toolbox_notes', function (Blueprint $table): void {
        $table->id();
        $table->string('text');
    });
    $this->toolbox = $this->plugin(PluginFixtures::path('toolbox'))->enable();
});

afterEach(function (): void {
    Toolbox::reset();
    PluginFixtures::forget();
});

it('previews and runs a tool that changes things, as the person named (issue 1304)', function (): void {
    $editor = $this->person('editor');
    $run = $this->toolbox->tool('draft-post', ['title' => 'From a test'], as: $editor);

    expect($run->refused)->toBeNull()
        ->and($run->summary)->toBe('Drafted a post.')
        ->and($run->changes[0]->what)->toBe('A draft post: From a test')
        ->and(Content::query()->findOrFail($run->output['id'])->author_id)->toBe($editor->id);
});

it('runs a tool that only reads', function (): void {
    DB::table('toolbox_notes')->insert(['text' => 'Rope']);

    expect($this->toolbox->tool('count-notes')->output)->toBe(['count' => 1]);
});

it('answers a refusal with its kind, its sentence and the fields refused', function (): void {
    expect($this->toolbox->tool('add-note', ['text' => 5])->refused)->toBe('invalid')
        ->and($this->toolbox->tool('add-note', ['text' => 5])->errors)->toHaveKey('input.text')
        ->and($this->toolbox->tool('clear-notes', as: $this->person('author'))->refused)->toBe('permission');

    Toolbox::$runs['add-note'] = fn () => throw new ToolRefused('The toolbox is full.');
    $run = $this->toolbox->tool('add-note', ['text' => 'Rope']);

    expect($run->refused)->toBe('refused')->and($run->summary)->toBe('The toolbox is full.');
});
