<?php

/**
 * Finds, in one PHP file's tokens, the places that break the worker-safety
 * rules a scan can see when they are written plainly (issue 946;
 * docs/guides/developers/plugins/worker-safety.md): static state, globals
 * and the environment, a plugin's own class writing a property after its
 * constructor, Laravel's shared state, and PHP's process settings. A name
 * built at run time, an alias or a call through a variable goes unseen, so
 * the scan stops honest mistakes, not hidden intent.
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
    private const array PROCESS = ['ini_set', 'setlocale', 'date_default_timezone_set', 'set_error_handler', 'set_exception_handler', 'register_shutdown_function', 'mt_srand'];

    /** Facades whose methods change Laravel's shared state, by lower-case short name, then method. */
    private const array FACADES = [
        'config' => ['set'],
        'app' => ['setlocale', 'bind', 'singleton', 'scoped', 'instance', 'extend'],
        'view' => ['share'],
        'url' => ['forcerooturl'],
        'event' => ['listen'],
    ];

    /** Helpers whose answer, called with no argument, changes Laravel's shared state through these methods. */
    private const array HELPERS = [
        'config' => ['set'],
        'app' => ['setlocale', 'bind', 'singleton', 'scoped', 'instance', 'extend'],
        'view' => ['share'],
        'url' => ['forcerooturl'],
    ];

    /** Tokens that may stand between `static` and a property's or variable's name. */
    private const array BEFORE_NAME = [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_VAR, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ARRAY, T_CALLABLE, T_NS_SEPARATOR];

    /** Assignment and increment operators, which write what stands before them. */
    private const array WRITES = [T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL, T_MOD_EQUAL, T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_POW_EQUAL, T_COALESCE_EQUAL, T_INC, T_DEC];

    /**
     * Each place in this source that breaks one of $rules, in line order.
     * $pluginClass is the plugin's own class, as the manifest names it,
     * whose methods other than the constructor may not write a property of
     * its own; null for a theme's file.
     *
     * @param  list<PhpToken>  $tokens  the file's tokens, whitespace and comments left out
     * @param  string  $file  the file's path inside the plugin or theme
     * @param  list<int>  $rules
     *
     * @return list<WorkerFinding>
     */
    public function findIn(array $tokens, string $file, ?string $pluginClass, array $rules): array
    {
        $found = [];
        $count = count($tokens);
        $own = $pluginClass === null ? null : strtolower(ltrim($pluginClass, '\\'));
        $namespace = '';
        $depth = 0;
        $scope = new WorkerScope;

        for ($at = 0; $at < $count; $at++) {
            $token = $tokens[$at];
            $before = $tokens[$at - 1] ?? null;
            $after = $tokens[$at + 1] ?? null;

            if ($token->is(T_NAMESPACE) && $after?->is([T_STRING, T_NAME_QUALIFIED]) === true) {
                $namespace = $after->text;

                continue;
            }

            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;

                if ($scope->pendingClass !== null) {
                    [$scope->class, $scope->classDepth, $scope->pendingClass] = [$scope->pendingClass, $depth, null];
                } elseif ($scope->pendingMethod !== null && $scope->inClassBody($depth - 1)) {
                    [$scope->method, $scope->methodDepth, $scope->pendingMethod] = [$scope->pendingMethod, $depth, null];
                }

                continue;
            }

            if ($token->text === '}') {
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

            if ($token->is(T_CLASS) && $before?->is([T_DOUBLE_COLON, T_NEW]) !== true && $after?->is(T_STRING) === true && $scope->class === null) {
                $scope->pendingClass = strtolower(ltrim($namespace.'\\'.$after->text, '\\'));
            }

            if ($token->is(T_FUNCTION) && $inClassBody && $after !== null) {
                $scope->pendingMethod = strtolower($after->text);
            }

            $outsideConstructor = $scope->outsideConstructorOf($own);

            $finding = match (true) {
                $token->is(T_STATIC) => in_array(WorkerFinding::STATICS, $rules, true) ? $this->statics($tokens, $at, $inClassBody) : null,
                $token->is(T_GLOBAL) => in_array(WorkerFinding::GLOBALS, $rules, true) ? [WorkerFinding::GLOBALS, __('It uses a global variable.')] : null,
                $token->is(T_VARIABLE) => $this->variable($tokens, $at, $rules, $outsideConstructor),
                $token->is(T_EXIT) => in_array(WorkerFinding::PROCESS, $rules, true) ? [WorkerFinding::PROCESS, __('It stops the whole process with :call.', ['call' => strtolower(ltrim($token->text, '\\'))])] : null,
                $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) => $this->call($tokens, $at, $rules),
                default => null,
            };

            if ($finding !== null) {
                $found[] = new WorkerFinding($file, $token->line, $finding[0], $finding[1]);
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
     * Rule 2's `$GLOBALS` and writes to `$_ENV` or `$_SERVER`, and rule 3's
     * write to the plugin's own property after its constructor.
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

        if ($name !== '$this' || ! $outsideConstructor || ! in_array(WorkerFinding::CONSTRUCTOR_ONLY, $rules, true)) {
            return null;
        }

        $arrow = $tokens[$at + 1] ?? null;
        $property = $tokens[$at + 2] ?? null;

        if ($arrow?->is(T_OBJECT_OPERATOR) !== true || $property?->is(T_STRING) !== true) {
            return null;
        }

        return $this->writes($tokens, $at, $at + 3)
            ? [WorkerFinding::CONSTRUCTOR_ONLY, __('It changes $this->:property after the constructor.', ['property' => $property->text])]
            : null;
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
     * process functions, a facade's switch such as `Config::set()`, or a
     * helper's, such as `config([...])` or `app()->bind()`.
     *
     * @param  list<PhpToken>  $tokens
     * @param  list<int>  $rules
     *
     * @return array{0: int, 1: string}|null
     */
    private function call(array $tokens, int $at, array $rules): ?array
    {
        $token = $tokens[$at];
        $before = $tokens[$at - 1] ?? null;
        $after = $tokens[$at + 1] ?? null;
        $name = strtolower(ltrim($token->text, '\\'));
        $short = strtolower((string) preg_replace('/^.*\\\\/', '', $token->text));

        if ($after?->is(T_DOUBLE_COLON) === true) {
            $method = $tokens[$at + 2] ?? null;
            $methods = self::FACADES[$short] ?? [];

            if (in_array(WorkerFinding::FRAMEWORK, $rules, true) && $method?->is(T_STRING) === true && in_array(strtolower($method->text), $methods, true) && ($tokens[$at + 3] ?? null)?->text === '(') {
                return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => $token->text.'::'.$method->text.'()'])];
            }

            return null;
        }

        if ($after?->text !== '(' || $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST]) === true) {
            return null;
        }

        if ($name === 'putenv' && in_array(WorkerFinding::GLOBALS, $rules, true)) {
            return [WorkerFinding::GLOBALS, __('It changes the environment with :call, which every later request would see.', ['call' => 'putenv()'])];
        }

        if (in_array($name, self::PROCESS, true) && in_array(WorkerFinding::PROCESS, $rules, true)) {
            return [WorkerFinding::PROCESS, __('It changes PHP’s settings for the whole process with :call.', ['call' => $name.'()'])];
        }

        if (! in_array(WorkerFinding::FRAMEWORK, $rules, true) || ! array_key_exists($name, self::HELPERS)) {
            return null;
        }

        // config([...]) writes the configuration.
        if ($name === 'config' && ($tokens[$at + 2] ?? null)?->text === '[') {
            return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => 'config([...])'])];
        }

        $arrow = $tokens[$at + 3] ?? null;
        $method = $tokens[$at + 4] ?? null;

        if (($tokens[$at + 2] ?? null)?->text === ')' && $arrow?->is(T_OBJECT_OPERATOR) === true && $method?->is(T_STRING) === true
            && in_array(strtolower($method->text), self::HELPERS[$name], true) && ($tokens[$at + 5] ?? null)?->text === '(') {
            return [WorkerFinding::FRAMEWORK, __('It changes Laravel’s shared state with :call.', ['call' => $name.'()->'.$method->text.'()'])];
        }

        return null;
    }
}
