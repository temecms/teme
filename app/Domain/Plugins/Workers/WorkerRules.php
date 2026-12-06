<?php

/**
 * Finds, in one PHP file's tokens, the places that break the worker-safety
 * rules a scan can see when they are written plainly (issue 946;
 * docs/guides/developers/plugins/worker-safety.md): static state, globals
 * and the environment, a plugin's own class writing a property after its
 * constructor, Laravel's shared state, and PHP's process settings. A name
 * built at run time or a call through a variable goes unseen, so the scan
 * stops honest mistakes, not hidden intent.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Workers;

use PhpToken;

final readonly class WorkerRules
{
    /** Every rule the scan checks in a plugin's own code. */
    public const array PLUGIN = [WorkerFinding::STATICS, WorkerFinding::GLOBALS, WorkerFinding::CONSTRUCTOR_ONLY, WorkerFinding::FRAMEWORK, WorkerFinding::PROCESS];

    /** The rules the scan checks in a theme's composers and views. */
    public const array THEME = [WorkerFinding::STATICS, WorkerFinding::GLOBALS, WorkerFinding::FRAMEWORK, WorkerFinding::PROCESS];

    /** PHP functions that change the whole process's settings, by lower-case name. */
    private const array PROCESS = ['ini_set', 'setlocale', 'date_default_timezone_set', 'set_error_handler', 'set_exception_handler', 'register_shutdown_function', 'mt_srand', 'srand'];

    /** PHP functions that change the process's settings only when given an argument, and otherwise read them. */
    private const array PROCESS_WITH_ARGUMENT = ['error_reporting'];

    /** Classes whose static methods change Laravel's shared state, by lower-case full name, then method. */
    private const array FACADES = [
        'illuminate\support\facades\config' => ['set', 'push', 'prepend'],
        'illuminate\support\facades\app' => ['setlocale', 'bind', 'singleton', 'scoped', 'instance', 'extend'],
        'illuminate\support\facades\view' => ['share'],
        'illuminate\support\facades\url' => ['forcerooturl'],
        'illuminate\support\facades\event' => ['listen'],
        'illuminate\support\facades\lang' => ['setlocale'],
        'illuminate\support\facades\date' => ['setlocale'],
        'illuminate\support\carbon' => ['setlocale'],
        'carbon\carbon' => ['setlocale'],
        'carbon\carbonimmutable' => ['setlocale'],
    ];

    /** Laravel's global aliases for those facades, reached by a name in the global namespace. */
    private const array ALIASES = [
        'config' => 'illuminate\support\facades\config',
        'app' => 'illuminate\support\facades\app',
        'view' => 'illuminate\support\facades\view',
        'url' => 'illuminate\support\facades\url',
        'event' => 'illuminate\support\facades\event',
        'lang' => 'illuminate\support\facades\lang',
        'date' => 'illuminate\support\facades\date',
    ];

    /** Helpers whose answer, called with no argument, changes Laravel's shared state through these methods. */
    private const array HELPERS = [
        'config' => ['set', 'push', 'prepend'],
        'app' => ['setlocale', 'bind', 'singleton', 'scoped', 'instance', 'extend'],
        'view' => ['share'],
        'url' => ['forcerooturl'],
        'trans' => ['setlocale'],
    ];

    /** Services, by the name the container knows them by, whose methods change Laravel's shared state. */
    private const array SERVICES = [
        'config' => ['set', 'push', 'prepend'],
        'view' => ['share'],
        'url' => ['forcerooturl'],
        'events' => ['listen'],
        'translator' => ['setlocale'],
    ];

    /** PHP functions that change, by reference, what is passed to them first. */
    private const array BY_REFERENCE = [
        'array_push', 'array_unshift', 'array_pop', 'array_shift', 'array_splice', 'array_walk', 'array_multisort', 'settype',
        'sort', 'rsort', 'usort', 'asort', 'arsort', 'uasort', 'ksort', 'krsort', 'uksort', 'natsort', 'natcasesort', 'shuffle',
    ];

    /** Tokens that may stand between `static` and a property's or variable's name. */
    private const array BEFORE_NAME = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_VAR, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, T_NS_SEPARATOR];

    /** Assignment and increment operators, which write what stands before them. */
    private const array WRITES = [T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL, T_MOD_EQUAL, T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_POW_EQUAL, T_COALESCE_EQUAL, T_INC, T_DEC];

    /** Tokens that call, and so can't stand before a function's name. */
    private const array NOT_A_FUNCTION = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST];

    /**
     * Each place in this source that breaks one of $rules, in line order.
     * Rule 3 is found in every class and trait, each finding naming the
     * one whose property it writes: the caller keeps those of the plugin's
     * own class and the traits it uses.
     *
     * @param  list<PhpToken>  $tokens  the file's tokens, whitespace and comments left out
     * @param  string  $file  the file's path inside the plugin or theme
     * @param  list<int>  $rules
     *
     * @return list<WorkerFinding>
     */
    public function findIn(array $tokens, string $file, array $rules): array
    {
        $found = [];
        $count = count($tokens);
        $namespace = '';
        $uses = [];
        $depth = 0;
        $scope = new WorkerScope;

        for ($at = 0; $at < $count; $at++) {
            $token = $tokens[$at];
            $before = $tokens[$at - 1] ?? null;
            $after = $tokens[$at + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $after?->is([T_STRING, T_NAME_QUALIFIED]) === true) {
                [$namespace, $uses] = [$after->text, []];

                continue;
            }

            if ($token->is(T_USE) && $scope->class === null && $after?->text !== '(') {
                $at = $this->imports($tokens, $at + 1, $uses);

                continue;
            }

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;

                if ($scope->pendingClass !== null) {
                    [$scope->class, $scope->classDepth, $scope->pendingClass] = [$scope->pendingClass, $depth, null];
                } elseif ($scope->pendingMethod !== null && $scope->inClassBody($depth - 1)) {
                    [$scope->method, $scope->methodDepth, $scope->pendingMethod] = [$scope->pendingMethod, $depth, null];
                } elseif ($scope->pendingClosure) {
                    $scope->closureDepth = $scope->closureDepth === 0 ? $depth : $scope->closureDepth;
                    $scope->pendingClosure = false;
                }

                continue;
            }

            if ($token->text === '}') {
                if ($scope->closureDepth === $depth) {
                    $scope->closureDepth = 0;
                }

                if ($scope->method !== null && $depth === $scope->methodDepth) {
                    $scope->method = null;
                }

                if ($scope->inClassBody($depth)) {
                    $scope->class = null;
                }

                $depth--;

                continue;
            }

            $inClassBody = $scope->inClassBody($depth);

            if ($token->text === ';' && $inClassBody) {
                // An abstract or interface method has no body.
                $scope->pendingMethod = null;
            }

            if ((($token->is(T_CLASS) && $before?->is([T_DOUBLE_COLON, T_NEW]) !== true) || $token->is(T_TRAIT)) && $after?->is(T_STRING) === true && $scope->class === null) {
                $scope->pendingClass = strtolower(ltrim($namespace.'\\'.$after->text, '\\'));
            }

            if ($token->is(T_FUNCTION) && $inClassBody && $after !== null) {
                $scope->pendingMethod = strtolower($after->text);
            } elseif ($token->is(T_FUNCTION) && $scope->inConstructor()) {
                // A closure the constructor makes runs after it.
                $scope->pendingClosure = true;
            } elseif ($token->is(T_FN) && $scope->inConstructor()) {
                $scope->arrowEnd = max($scope->arrowEnd, $this->arrowEnd($tokens, $at));
            }

            $finding = match (true) {
                $token->is(T_STATIC) => in_array(WorkerFinding::STATICS, $rules, true) ? $this->statics($tokens, $at, $inClassBody) : null,
                $token->is(T_GLOBAL) => in_array(WorkerFinding::GLOBALS, $rules, true) ? [WorkerFinding::GLOBALS, __('It uses a global variable.')] : null,
                $token->is(T_VARIABLE) => $this->variable($tokens, $at, $rules, $scope->outsideConstructor($at)),
                $token->is(T_EXIT) => in_array(WorkerFinding::PROCESS, $rules, true) ? [WorkerFinding::PROCESS, __('It stops the whole process with :call.', ['call' => strtolower(ltrim($token->text, '\\'))])] : null,
                $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) => $this->call($tokens, $at, $rules, $namespace, $uses),
                default => null,
            };

            if ($finding !== null) {
                $found[] = new WorkerFinding($file, $token->line, $finding[0], $finding[1], $finding[0] === WorkerFinding::CONSTRUCTOR_ONLY ? $scope->class : null);
            }
        }

        return $found;
    }

    /**
     * Rule 1: `static` before a property's name in a class's body, or a
     * `static $name` statement elsewhere; never `static` before a method, a
     * closure, `::`, `new`, `instanceof` or as a type.
     *
     * @param  list<PhpToken>  $tokens
     *
     * @return array{0: int, 1: string}|null
     */
    private function statics(array $tokens, int $at, bool $inClassBody): ?array
    {
        if (! $inClassBody) {
            $before = $tokens[$at - 1] ?? null;
            $startsStatement = $before === null || in_array($before->text, [';', '{', '}', ':'], true) || $before->is([T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML]);

            return $startsStatement && ($tokens[$at + 1] ?? null)?->is(T_VARIABLE) === true
                ? [WorkerFinding::STATICS, __('It keeps a value in a static variable.')]
                : null;
        }

        $count = count($tokens);

        for ($next = $at + 1; $next < $count; $next++) {
            $token = $tokens[$next];

            if ($token->is(T_VARIABLE)) {
                return [WorkerFinding::STATICS, __('It keeps a value in a static property.')];
            }

            if (! $token->is(self::BEFORE_NAME) && ! in_array($token->text, ['?', '|', '&'], true)) {
                return null;
            }
        }

        return null;
    }

    /**
     * Rule 2's `$GLOBALS` and writes to `$_ENV` or `$_SERVER`, rule 5's
     * `$this->app->bind()`, and rule 3's write to a property of `$this`
     * after the constructor: by name, through a variable, through
     * `{…}`, by reference or through a function that changes it.
     *
     * @param  list<PhpToken>  $tokens
     * @param  list<int>  $rules
     *
     * @return array{0: int, 1: string}|null
     */
    private function variable(array $tokens, int $at, array $rules, bool $outsideConstructor): ?array
    {
        $name = $tokens[$at]->text;

        if (in_array(WorkerFinding::GLOBALS, $rules, true)) {
            if ($name === '$GLOBALS') {
                return [WorkerFinding::GLOBALS, __('It uses a global variable.')];
            }

            if (in_array($name, ['$_ENV', '$_SERVER'], true) && $this->writes($tokens, $at, $at + 1)) {
                return [WorkerFinding::GLOBALS, __('It writes to :name, which every later request would see.', ['name' => $name])];
            }
        }

        $property = $tokens[$at + 2] ?? null;

        if ($name !== '$this' || ($tokens[$at + 1] ?? null)?->is(T_OBJECT_OPERATOR) !== true || $property === null) {
            return null;
        }

        $method = $tokens[$at + 4] ?? null;

        if (in_array(WorkerFinding::FRAMEWORK, $rules, true) && strtolower($property->text) === 'app' && ($tokens[$at + 3] ?? null)?->is(T_OBJECT_OPERATOR) === true
            && $method?->is(T_STRING) === true && in_array(strtolower($method->text), self::HELPERS['app'], true) && ($tokens[$at + 5] ?? null)?->text === '(') {
            return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => '$this->app->'.$method->text.'()'])];
        }

        if (! $outsideConstructor || ! in_array(WorkerFinding::CONSTRUCTOR_ONLY, $rules, true)) {
            return null;
        }

        [$shown, $end] = match (true) {
            $property->is([T_STRING, T_VARIABLE]) => [$property->text, $at + 3],
            $property->text === '{' => $this->braced($tokens, $at + 2),
            default => [null, 0],
        };

        return $shown !== null && ($this->writes($tokens, $at, $end) || $this->byReference($tokens, $at))
            ? [WorkerFinding::CONSTRUCTOR_ONLY, __('It changes $this->:property after the constructor.', ['property' => $shown])]
            : null;
    }

    /**
     * A `{…}` property name from its opening brace at $at, as written, and
     * where it ends.
     *
     * @param  list<PhpToken>  $tokens
     *
     * @return array{0: string, 1: int}
     */
    private function braced(array $tokens, int $at): array
    {
        $count = count($tokens);
        $open = 0;
        $shown = '';

        for ($next = $at; $next < $count; $next++) {
            $text = $tokens[$next]->text;
            $shown .= $text;
            $open += match ($text) {
                '{' => 1,
                '}' => -1,
                default => 0,
            };

            if ($open === 0) {
                break;
            }
        }

        return [$shown, $next + 1];
    }

    /**
     * Whether what starts at $at is taken by reference, `&$this->a`, or
     * handed first to a function that changes it, such as `array_push()`.
     *
     * @param  list<PhpToken>  $tokens
     */
    private function byReference(array $tokens, int $at): bool
    {
        $before = $tokens[$at - 1] ?? null;
        $earlier = $tokens[$at - 2] ?? null;

        if ($before?->text === '&') {
            return $earlier !== null && (in_array($earlier->text, ['=', '(', ',', '['], true) || $earlier->is(T_DOUBLE_ARROW));
        }

        return $before?->text === '(' && $earlier?->is([T_STRING, T_NAME_FULLY_QUALIFIED]) === true
            && in_array(strtolower(ltrim($earlier->text, '\\')), self::BY_REFERENCE, true)
            && ($tokens[$at - 3] ?? null)?->is(self::NOT_A_FUNCTION) !== true;
    }

    /**
     * Whether what starts at $start and ends before $end, with any `[…]`
     * after it, is written: assigned, incremented, decremented or unset.
     *
     * @param  list<PhpToken>  $tokens
     */
    private function writes(array $tokens, int $start, int $end): bool
    {
        $before = $tokens[$start - 1] ?? null;

        if ($before?->is([T_INC, T_DEC]) === true || ($before?->text === '(' && ($tokens[$start - 2] ?? null)?->is(T_UNSET) === true)) {
            return true;
        }

        $count = count($tokens);
        $next = $end;

        while ($next < $count && $tokens[$next]->text === '[') {
            $open = 0;

            for (; $next < $count; $next++) {
                $open += match ($tokens[$next]->text) {
                    '[' => 1,
                    ']' => -1,
                    default => 0,
                };

                if ($open === 0) {
                    break;
                }
            }

            $next++;
        }

        $after = $tokens[$next] ?? null;

        return $after !== null && ($after->text === '=' || $after->is(self::WRITES));
    }

    /**
     * Rules 2, 5 and 6 in a call written plainly: `putenv()`, one of PHP's
     * process functions, a facade's switch such as `Config::set()`, matched
     * by its full name through the file's use statements, or a helper's,
     * such as `config([...])`, `app()->bind()` or `app('config')->set()`.
     *
     * @param  list<PhpToken>  $tokens
     * @param  list<int>  $rules
     * @param  array<string, string>  $uses
     *
     * @return array{0: int, 1: string}|null
     */
    private function call(array $tokens, int $at, array $rules, string $namespace, array $uses): ?array
    {
        $token = $tokens[$at];
        $before = $tokens[$at - 1] ?? null;
        $after = $tokens[$at + 1] ?? null;
        $framework = in_array(WorkerFinding::FRAMEWORK, $rules, true);

        if ($after?->is(T_DOUBLE_COLON) === true) {
            $method = $tokens[$at + 2] ?? null;
            $methods = self::FACADES[$this->resolve($token, $namespace, $uses)] ?? [];

            if ($framework && $method?->is(T_STRING) === true && in_array(strtolower($method->text), $methods, true) && ($tokens[$at + 3] ?? null)?->text === '(') {
                return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => $token->text.'::'.$method->text.'()'])];
            }

            return null;
        }

        if ($after?->text !== '(' || $before?->is(self::NOT_A_FUNCTION) === true) {
            return null;
        }

        $name = strtolower(ltrim($token->text, '\\'));

        if ($name === 'putenv' && in_array(WorkerFinding::GLOBALS, $rules, true)) {
            return [WorkerFinding::GLOBALS, __('It changes the environment with :call, which every later request would see.', ['call' => 'putenv()'])];
        }

        $process = in_array($name, self::PROCESS, true) || (in_array($name, self::PROCESS_WITH_ARGUMENT, true) && ($tokens[$at + 2] ?? null)?->text !== ')');

        if ($process && in_array(WorkerFinding::PROCESS, $rules, true)) {
            return [WorkerFinding::PROCESS, __('It changes PHP’s settings for the whole process with :call.', ['call' => $name.'()'])];
        }

        return $framework ? $this->helper($tokens, $at, $name) : null;
    }

    /**
     * Rule 5 through a helper: `config([...])`, a helper's answer such as
     * `app()->bind()`, or a service the container resolves by name, such as
     * `app('config')->set()`.
     *
     * @param  list<PhpToken>  $tokens
     *
     * @return array{0: int, 1: string}|null
     */
    private function helper(array $tokens, int $at, string $name): ?array
    {
        $argument = $tokens[$at + 2] ?? null;

        // config([...]) writes the configuration.
        if ($name === 'config' && $argument?->text === '[') {
            return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => 'config([...])'])];
        }

        [$methods, $shown, $next] = match (true) {
            $argument?->text === ')' && array_key_exists($name, self::HELPERS) => [self::HELPERS[$name], $name.'()', $at + 3],
            in_array($name, ['app', 'resolve'], true) && $argument?->is(T_CONSTANT_ENCAPSED_STRING) === true && ($tokens[$at + 3] ?? null)?->text === ')' => [self::SERVICES[strtolower(trim($argument->text, '\'"'))] ?? [], $name.'('.$argument->text.')', $at + 4],
            default => [[], '', 0],
        };

        $method = $tokens[$next + 1] ?? null;

        if ($methods === [] || ($tokens[$next] ?? null)?->is(T_OBJECT_OPERATOR) !== true || $method?->is(T_STRING) !== true
            || ! in_array(strtolower($method->text), $methods, true) || ($tokens[$next + 2] ?? null)?->text !== '(') {
            return null;
        }

        return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => $shown.'->'.$method->text.'()'])];
    }

    /**
     * A class name as PHP resolves it in this file, lower-case: through its
     * use statements, else in its namespace; a name in the global namespace
     * that Laravel aliases, such as `Config`, is the facade it stands for.
     *
     * @param  array<string, string>  $uses
     */
    private function resolve(PhpToken $token, string $namespace, array $uses): string
    {
        if ($token->is(T_NAME_FULLY_QUALIFIED)) {
            $full = ltrim($token->text, '\\');
        } else {
            $parts = explode('\\', $token->text, 2);
            $first = strtolower($parts[0]);
            $full = array_key_exists($first, $uses)
                ? $uses[$first].(isset($parts[1]) ? '\\'.$parts[1] : '')
                : ltrim($namespace.'\\'.$token->text, '\\');
        }

        $full = strtolower($full);

        return self::ALIASES[$full] ?? $full;
    }

    /**
     * Reads one use statement from $at, adding its class imports by
     * lower-case alias, and returns where it ends. A function or constant
     * import is skipped, and a trait's `{…}` is left for the caller.
     *
     * @param  list<PhpToken>  $tokens
     * @param  array<string, string>  $uses
     */
    private function imports(array $tokens, int $at, array &$uses): int
    {
        $count = count($tokens);
        $skip = ($tokens[$at] ?? null)?->is([T_FUNCTION, T_CONST]) === true;
        $prefix = '';
        $name = null;
        $alias = null;

        for (; $at < $count && $tokens[$at]->text !== ';'; $at++) {
            $token = $tokens[$at];

            if ($token->text === '{' && ($tokens[$at - 1] ?? null)?->is(T_NS_SEPARATOR) !== true) {
                return $at - 1;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && ($tokens[$at + 1] ?? null)?->is(T_NS_SEPARATOR) === true) {
                $prefix = ltrim($token->text, '\\').'\\';
                $at++;
            } elseif ($token->is(T_AS)) {
                $alias = $tokens[$at + 1]->text ?? null;
                $at++;
            } elseif ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                $name = $prefix.ltrim($token->text, '\\');
            } elseif (in_array($token->text, [',', '}'], true) && $name !== null) {
                $skip || $uses[strtolower($alias ?? (string) preg_replace('/^.*\\\\/', '', $name))] = strtolower($name);
                $name = $alias = null;
            }
        }

        if ($name !== null && ! $skip) {
            $uses[strtolower($alias ?? (string) preg_replace('/^.*\\\\/', '', $name))] = strtolower($name);
        }

        return $at;
    }

    /**
     * Where an arrow function starting at $at ends: the first `;`, `,` or
     * closing bracket outside any bracket of its own after its `=>`.
     *
     * @param  list<PhpToken>  $tokens
     */
    private function arrowEnd(array $tokens, int $at): int
    {
        $count = count($tokens);
        $open = 0;
        $body = false;

        for ($next = $at + 1; $next < $count; $next++) {
            $token = $tokens[$next];

            if (in_array($token->text, ['(', '[', '{'], true) || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $open++;
            } elseif ($open === 0 && $body && in_array($token->text, [';', ',', ')', ']', '}'], true)) {
                return $next;
            } elseif (in_array($token->text, [')', ']', '}'], true)) {
                $open--;
            } elseif ($open === 0 && $token->is(T_DOUBLE_ARROW)) {
                $body = true;
            }
        }

        return $count;
    }
}
