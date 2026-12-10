<?php

/**
 * Settings › AI's section "Models" (I-315): a model and a fallback for every
 * registered task, each written provider:model, and the check that each names
 * a registered provider, a model it lists and a model able to do what the
 * task needs. Also how the rest of Teme reads a task's choice.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Settings\SettingsCheck;
use InvalidArgumentException;
use Teme\Contracts\Settings\Setting;
use Teme\Contracts\Settings\SettingsReader;
use UnexpectedValueException;

final readonly class ModelChoices implements AiSettingsSection, SettingsCheck
{
    /**
     * The stem of the model chosen for runs with tools: runs_model and
     * runs_fallback. One choice serves every plugin's runs, which a plugin's
     * own task model never does.
     *
     * @since 1.24.0
     */
    public const string RUNS = 'runs';

    public function __construct(
        private AiTasks $tasks,
        private AiProviders $providers,
        private SettingsReader $settings,
    ) {}

    public function order(): int
    {
        return 200;
    }

    public function key(): string
    {
        return 'models';
    }

    public function label(): string
    {
        return 'Models';
    }

    public function settings(): array
    {
        $settings = [];

        foreach ($this->tasks->all() as $task) {
            $label = $task->label();
            $settings[] = Setting::text(self::modelKey($task->key()), "Model for {$label}", "The provider and model that answer, written provider:model. Empty switches {$label} off.", '0.1.0')->maxLength(200);
            $settings[] = Setting::text(self::fallbackKey($task->key()), "Fallback for {$label}", 'Asked once when the first model can’t be reached or is busy, written provider:model. Optional.', '0.1.0')->maxLength(200);
        }

        $settings[] = Setting::text(self::modelKey(self::RUNS), 'Runs with tools: model', 'The provider and model a plugin’s runs with tools use, written provider:model. Only models that can use tools are offered. Empty switches runs with tools off.', '1.24.0')->maxLength(200);
        $settings[] = Setting::text(self::fallbackKey(self::RUNS), 'Runs with tools: fallback', 'Asked once when the first model can’t be reached or is busy before its first round, written provider:model. Optional.', '1.24.0')->maxLength(200);

        return $settings;
    }

    public static function modelKey(string $task): string
    {
        return str_replace('-', '_', $task).'_model';
    }

    public static function fallbackKey(string $task): string
    {
        return str_replace('-', '_', $task).'_fallback';
    }

    /**
     * A registered task's model and fallback, or null when no model is chosen
     * or the choice can't be read.
     */
    public function for(string $task): ?ModelChoice
    {
        $primary = ModelRef::parse($this->settings->string(AiSettings::KEY, self::modelKey($task)));

        if ($primary === null) {
            return null;
        }

        return new ModelChoice($primary, ModelRef::parse($this->settings->string(AiSettings::KEY, self::fallbackKey($task))));
    }

    /**
     * A plugin task's model and fallback, read from `{stem}_model` and
     * `{stem}_fallback`, or null when no model is chosen, the choice can't be
     * read, or the settings aren't registered.
     *
     * @since 1.0.0
     */
    public function forStem(string $stem): ?ModelChoice
    {
        try {
            $primary = ModelRef::parse($this->settings->string(AiSettings::KEY, $stem.'_model'));
            $fallback = $primary === null ? null : ModelRef::parse($this->settings->string(AiSettings::KEY, $stem.'_fallback'));
        } catch (InvalidArgumentException|UnexpectedValueException) {
            return null;
        }

        return $primary === null ? null : new ModelChoice($primary, $fallback);
    }

    public function group(): string
    {
        return AiSettings::KEY;
    }

    public function problems(array $values): array
    {
        $problems = [];

        foreach ($this->tasks->all() as $task) {
            $modelKey = self::modelKey($task->key());
            $fallbackKey = self::fallbackKey($task->key());
            $model = $this->value($values, $modelKey);
            $fallback = $this->value($values, $fallbackKey);

            if (array_key_exists($modelKey, $values) && $model !== '') {
                $problem = $this->problem($model, $task->capabilities(), $task->label());

                if ($problem !== null) {
                    $problems["values.{$modelKey}"] = $problem;
                }
            }

            if (array_key_exists($fallbackKey, $values) && $fallback !== '') {
                $same = ModelRef::parse($fallback)?->toString();

                $problem = match (true) {
                    $model === '' => 'Choose a model before its fallback.',
                    $same !== null && $same === ModelRef::parse($model)?->toString() => 'Choose a fallback that differs from the model.',
                    default => $this->problem($fallback, $task->capabilities(), $task->label()),
                };

                if ($problem !== null) {
                    $problems["values.{$fallbackKey}"] = $problem;
                }
            }
        }

        $modelKey = self::modelKey(self::RUNS);
        $fallbackKey = self::fallbackKey(self::RUNS);
        $model = $this->value($values, $modelKey);
        $fallback = $this->value($values, $fallbackKey);
        $needs = [AiCapability::Text, AiCapability::Tools];

        if (array_key_exists($modelKey, $values) && $model !== '') {
            $problem = $this->problem($model, $needs, 'runs with tools');

            if ($problem !== null) {
                $problems["values.{$modelKey}"] = $problem;
            }
        }

        if (array_key_exists($fallbackKey, $values) && $fallback !== '') {
            $same = ModelRef::parse($fallback)?->toString();

            $problem = match (true) {
                $model === '' => 'Choose a model before its fallback.',
                $same !== null && $same === ModelRef::parse($model)?->toString() => 'Choose a fallback that differs from the model.',
                default => $this->problem($fallback, $needs, 'runs with tools'),
            };

            if ($problem !== null) {
                $problems["values.{$fallbackKey}"] = $problem;
            }
        }

        return $problems;
    }

    /**
     * A value as the form sent it, or as stored when the form left it out; a
     * value that isn't text is left to its type's own rule.
     *
     * @param  array<string, mixed>  $values
     */
    private function value(array $values, string $key): string
    {
        $value = array_key_exists($key, $values) ? $values[$key] : $this->settings->string(AiSettings::KEY, $key);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param  list<AiCapability>  $needs
     */
    private function problem(string $value, array $needs, string $label): ?string
    {
        $ref = ModelRef::parse($value);

        if ($ref === null) {
            return 'Write the model as provider:model.';
        }

        $provider = $this->providers->find($ref->provider);

        if ($provider === null) {
            return "Teme has no AI provider called {$ref->provider}.";
        }

        $model = $this->providers->model($ref);

        if ($model === null) {
            return "{$provider->label()} has no model called {$ref->model}.";
        }

        return $model->can(...$needs) ? null : "{$model->label} can’t do everything {$label} needs.";
    }
}
