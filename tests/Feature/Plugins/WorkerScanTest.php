<?php

declare(strict_types=1);

use App\Domain\Plugins\CodeScan;
use App\Domain\Plugins\Workers\WorkerFinding;
use App\Domain\Plugins\Workers\WorkerRules;
use Tests\Fixtures\Plugins\PluginFixtures;

/**
 * The careless fixture's worker findings, as [file, line, rule].
 *
 * @return list<array{0: string, 1: int, 2: int}>
 */
function carelessFindings(?string $file = null): array
{
    $read = app(CodeScan::class)->read(PluginFixtures::path('careless'), PluginFixtures::composer('careless'), 'Tests\\Fixtures\\Plugins\\Careless\\Careless');
    $found = array_map(fn (WorkerFinding $finding): array => [$finding->file, $finding->line, $finding->rule], $read['worker']->findings);

    return array_values(array_filter($found, fn (array $finding): bool => $file === null || $finding[0] === $file));
}

it('finds each worker-safety rule broken, by file, line and rule', function (string $file, array $expected): void {
    expect(carelessFindings($file))->toBe($expected);
})->with([
    'rule 1: a static property and a static variable, never a static method, a static closure, static::, new static or instanceof static' => ['src/Counter.php', [['src/Counter.php', 15, 1], ['src/Counter.php', 21, 1]]],
    'rule 2: global, $GLOBALS, writes to $_SERVER and $_ENV, and putenv(), never a read' => ['src/Globals.php', [['src/Globals.php', 14, 2], ['src/Globals.php', 15, 2], ['src/Globals.php', 16, 2], ['src/Globals.php', 17, 2], ['src/Globals.php', 18, 2]]],
    'rule 3: the plugin’s own class writing a property after its constructor, never in it, nor another class' => ['src/Careless.php', [['src/Careless.php', 30, 3]]],
    'rule 5: Laravel’s shared state changed, never read' => ['src/Framework.php', [['src/Framework.php', 20, 5], ['src/Framework.php', 21, 5], ['src/Framework.php', 22, 5], ['src/Framework.php', 23, 5], ['src/Framework.php', 24, 5], ['src/Framework.php', 25, 5], ['src/Framework.php', 26, 5]]],
    'rule 6: PHP’s process settings changed, and exit' => ['src/Process.php', [['src/Process.php', 14, 6], ['src/Process.php', 15, 6], ['src/Process.php', 16, 6], ['src/Process.php', 17, 6], ['src/Process.php', 18, 6], ['src/Process.php', 19, 6], ['src/Process.php', 20, 6], ['src/Process.php', 23, 6], ['src/Process.php', 26, 6]]],
]);

it('says in one plain sentence what each finding is', function (): void {
    $findings = app(CodeScan::class)->read(PluginFixtures::path('careless'), PluginFixtures::composer('careless'), 'Tests\\Fixtures\\Plugins\\Careless\\Careless')['worker']->findings;
    $sentences = array_map(fn (WorkerFinding $finding): string => $finding->sentence, $findings);

    expect($sentences)->toContain('It changes $this->title after the constructor.')
        ->toContain('It keeps a value in a static property.')
        ->toContain('It keeps a value in a static variable.')
        ->toContain('It changes Laravel’s shared state with Config::set().')
        ->toContain('It changes PHP’s settings for the whole process with ini_set().')
        ->toContain('It stops the whole process with exit.');
});

it('finds nothing in a readonly plugin that keeps only its doors', function (): void {
    $read = app(CodeScan::class)->read(PluginFixtures::path('careful'), PluginFixtures::composer('careful'), 'Tests\\Fixtures\\Plugins\\Careful\\Careful');

    expect($read['worker']->findings)->toBe([])
        ->and($read['worker']->clean())->toBeTrue()
        ->and($read['problems'])->toBe([]);
});

it('checks rule 3 only in the class the manifest names', function (): void {
    $findings = app(CodeScan::class)->read(PluginFixtures::path('careless'), PluginFixtures::composer('careless'), 'Tests\\Fixtures\\Plugins\\Careless\\Counter')['worker']->findings;
    $ownClass = array_values(array_filter($findings, fn (WorkerFinding $finding): bool => $finding->rule === WorkerFinding::CONSTRUCTOR_ONLY));

    expect(array_map(fn (WorkerFinding $finding): array => [$finding->file, $finding->line], $ownClass))->toBe([['src/Counter.php', 24]]);
});

it('lists the direct dependencies core’s own vendor folder doesn’t hold as not checked', function (): void {
    expect(app(CodeScan::class)->read(PluginFixtures::path('careless'), PluginFixtures::composer('careless'))['worker']->unchecked)->toBe(['acme/stateful-cache'])
        ->and(app(CodeScan::class)->unchecked(['require' => ['php' => '^8.4', 'ext-json' => '*', 'laravel/framework' => '^13.0', 'teme/contracts' => '*']]))->toBe([])
        ->and(app(CodeScan::class)->unchecked(null))->toBe([]);
});

it('keeps today’s bounds, reading each file once in one pass', function (): void {
    $crowded = PluginFixtures::copy('careful');
    for ($i = 0; $i <= CodeScan::MOST_FILES; $i++) {
        file_put_contents("{$crowded}/src/Extra{$i}.php", "<?php\nfinal class Extra{$i} { private static int \$n = 0; }\n");
    }

    $read = app(CodeScan::class)->read($crowded, PluginFixtures::composer('careful'), 'Tests\\Fixtures\\Plugins\\Careful\\Careful');

    expect($read['problems'])->toBe(['It has more than '.CodeScan::MOST_FILES.' PHP files, so Teme can’t check them all.'])
        ->and($read['worker']->findings)->toHaveCount(CodeScan::MOST_FILES - 1);

    $large = PluginFixtures::copy('careful', files: ['src/Large.php' => "<?php\nstatic \$a = 1;\n".str_repeat('//', CodeScan::MOST_BYTES)]);
    $read = app(CodeScan::class)->read($large, PluginFixtures::composer('careful'), 'Tests\\Fixtures\\Plugins\\Careful\\Careful');

    expect($read['problems'])->toBe(['src/Large.php is larger than 1 MB, so Teme can’t check it.'])
        ->and($read['worker']->findings)->toBe([]);
});

it('finds no static variable where static names the class, a type or a closure', function (string $code): void {
    $tokens = array_values(array_filter(PhpToken::tokenize("<?php\nclass Idiom extends Base\n{\n    public function make(object \$o): static\n    {\n        {$code}\n    }\n}\n"), fn (PhpToken $token): bool => ! $token->isIgnorable()));

    expect((new WorkerRules)->findIn($tokens, 'src/Idiom.php', null, WorkerRules::PLUGIN))->toBe([]);
})->with([
    'instanceof static, then new static' => ['return $o instanceof static ? $o : new static();'],
    'new static' => ['return new static;'],
    'static::' => ['return static::$made ?? static::make($o);'],
    'a static return type' => ['return (fn (): static => $this)();'],
    'static fn' => ['$make = static fn ($a) => $a; return $make($o);'],
    'static function' => ['$make = static function ($a) { return $a; }; return $make($o);'],
]);

afterEach(fn () => PluginFixtures::forget());
