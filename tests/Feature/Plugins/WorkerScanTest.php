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
    'rule 3: the plugin’s own class writing a property after its constructor, by name, through a variable, by reference or in a closure the constructor makes, never in the constructor itself, nor another class' => ['src/Careless.php', [['src/Careless.php', 35, 3], ['src/Careless.php', 37, 3], ['src/Careless.php', 44, 3], ['src/Careless.php', 56, 3], ['src/Careless.php', 57, 3], ['src/Careless.php', 58, 3], ['src/Careless.php', 59, 3], ['src/Careless.php', 60, 3]]],
    'rule 3: a trait the plugin’s class uses' => ['src/Remembers.php', [['src/Remembers.php', 18, 3]]],
    'rule 3: a trait it uses through another trait' => ['src/Forgets.php', [['src/Forgets.php', 16, 3]]],
    'rule 5: Laravel’s shared state changed, through a facade by its full name, a helper or the container, never read' => ['src/Framework.php', [['src/Framework.php', 26, 5], ['src/Framework.php', 27, 5], ['src/Framework.php', 28, 5], ['src/Framework.php', 29, 5], ['src/Framework.php', 30, 5], ['src/Framework.php', 31, 5], ['src/Framework.php', 32, 5], ['src/Framework.php', 33, 5], ['src/Framework.php', 34, 5], ['src/Framework.php', 35, 5], ['src/Framework.php', 36, 5], ['src/Framework.php', 37, 5], ['src/Framework.php', 38, 5], ['src/Framework.php', 39, 5]]],
    'rule 5: never a class of the plugin’s own named like a facade' => ['src/Local/Config.php', []],
    'rule 6: PHP’s process settings changed, and exit, never error_reporting() read' => ['src/Process.php', [['src/Process.php', 14, 6], ['src/Process.php', 15, 6], ['src/Process.php', 16, 6], ['src/Process.php', 17, 6], ['src/Process.php', 18, 6], ['src/Process.php', 19, 6], ['src/Process.php', 20, 6], ['src/Process.php', 21, 6], ['src/Process.php', 22, 6], ['src/Process.php', 26, 6], ['src/Process.php', 29, 6]]],
]);

it('says in one plain sentence what each finding is', function (): void {
    $findings = app(CodeScan::class)->read(PluginFixtures::path('careless'), PluginFixtures::composer('careless'), 'Tests\\Fixtures\\Plugins\\Careless\\Careless')['worker']->findings;
    $sentences = array_map(fn (WorkerFinding $finding): string => $finding->sentence, $findings);

    expect($sentences)->toContain('It changes $this->title after the constructor.')
        ->toContain('It keeps a value in a static property.')
        ->toContain('It keeps a value in a static variable.')
        ->toContain('It changes Laravel’s shared state with Config::set().')
        ->toContain('It changes PHP’s settings for the whole process with ini_set().')
        ->toContain('It stops the whole process with exit.')
        ->toContain('It changes Laravel’s shared state with app(\'config\')->set().')
        ->toContain('It changes Laravel’s shared state with $this->app->bind().')
        ->toContain('It changes $this->{$name} after the constructor.');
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

    expect((new WorkerRules)->findIn($tokens, 'src/Idiom.php', WorkerRules::PLUGIN))->toBe([]);
})->with([
    'instanceof static, then new static' => ['return $o instanceof static ? $o : new static();'],
    'new static' => ['return new static;'],
    'static::' => ['return static::$made ?? static::make($o);'],
    'a static return type' => ['return (fn (): static => $this)();'],
    'static fn' => ['$make = static fn ($a) => $a; return $make($o);'],
    'static function' => ['$make = static function ($a) { return $a; }; return $make($o);'],
]);

it('matches a facade by its full name, as the file’s use statements and namespace resolve it', function (string $source, array $expected): void {
    $tokens = array_values(array_filter(PhpToken::tokenize($source), fn (PhpToken $token): bool => ! $token->isIgnorable()));
    $found = (new WorkerRules)->findIn($tokens, 'src/Names.php', WorkerRules::PLUGIN);

    expect(array_map(fn (WorkerFinding $finding): string => $finding->sentence, $found))->toBe($expected);
})->with([
    'a group use, with an alias' => ["<?php\nnamespace Acme;\nuse Illuminate\\Support\\Facades\\{Config, Lang as Words};\nConfig::set('a', 1);\nWords::setLocale('fr');\n", ['It changes Laravel’s shared state with Config::set().', 'It changes Laravel’s shared state with Words::setLocale().']],
    'Laravel’s alias, in the global namespace' => ["<?php\nConfig::set('a', 1);\n", ['It changes Laravel’s shared state with Config::set().']],
    'a class of its own, in its namespace' => ["<?php\nnamespace Acme;\nConfig::set('a', 1);\nLang::setLocale('fr');\n", []],
    'a function import, which names no class' => ["<?php\nnamespace Acme;\nuse function Illuminate\\Support\\Facades\\Config;\nConfig::set('a', 1);\n", []],
    'after a trait’s own block' => ["<?php\nnamespace Acme;\nuse Illuminate\\Support\\Facades\\Config;\nfinal class Plugin\n{\n    use Kept { keep as hold; }\n    public function go(): void { Config::set('a', 1); }\n}\n", ['It changes Laravel’s shared state with Config::set().']],
]);

it('finds no write in a read of a property, a bitwise and, or the constructor’s own body', function (): void {
    $source = "<?php\nfinal class Plugin\n{\n    public function __construct() { \$this->a = [1]; \$this->b = fn () => 1; }\n    public function go(int \$c): int { \$d = \$c & \$this->mask; \$this->counter->add(1); return count(\$this->a) + \$this->{'b'}(); }\n}\n";
    $tokens = array_values(array_filter(PhpToken::tokenize($source), fn (PhpToken $token): bool => ! $token->isIgnorable()));

    expect((new WorkerRules)->findIn($tokens, 'src/Plugin.php', WorkerRules::PLUGIN))->toBe([]);
});

it('finds no write where array_walk only reads a property', function (): void {
    $source = "<?php\nfinal class Plugin\n{\n    public function __construct() { \$this->a = [1]; }\n    public function go(): void { array_walk(\$this->a, fn (int \$value) => print(\$value)); }\n}\n";
    $tokens = array_values(array_filter(PhpToken::tokenize($source), fn (PhpToken $token): bool => ! $token->isIgnorable()));

    expect((new WorkerRules)->findIn($tokens, 'src/Plugin.php', WorkerRules::PLUGIN))->toBe([]);
});

afterEach(fn () => PluginFixtures::forget());
