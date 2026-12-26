<?php

/**
 * Answers what plugins ask the site's AI, as a service of its own behind the
 * door, so every check the door makes still runs: the task the plugin
 * declares, the person, the budgets and the limits. Each task answered here
 * has a model chosen for it, as an administrator chooses one in Settings › AI;
 * a task that isn't has none, and is refused as on a new site.
 *
 * @package Teme
 * @since   4.9.1
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Ai\AiCapability;
use App\Domain\Ai\AiFailure;
use App\Domain\Ai\AiFailureType;
use App\Domain\Ai\AiModel;
use App\Domain\Ai\AiPrompt;
use App\Domain\Ai\AiProvider;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResult;
use App\Domain\Ai\AiSettings;
use App\Domain\Ai\AiUsage;
use App\Domain\Ai\Models\AiActivity;
use App\Domain\Ai\Plugins\PluginAiSection;
use App\Domain\Ai\Plugins\PluginAiTasks;
use App\Domain\Settings\Operations\Input\UpdateSettingsInput;
use App\Domain\Settings\Operations\UpdateSettings;
use App\Domain\Settings\Queries\SettingsForm;
use App\Domain\Settings\SettingsRegistry;
use Closure;
use PHPUnit\Framework\Assert;
use Teme\Contracts\Ai\AiSource;

final class FakeAi implements AiProvider
{
    /** What the settings call it, before each model's colon. */
    public const string KEY = 'teme-testing';

    /** @var array<string, AiFailureType|array{text: string|null, data: array<string, mixed>|null, sources: list<AiSource>}> what each task answers */
    private array $answers = [];

    /** @var list<AiRequest> */
    private array $requests = [];

    /**
     * @param  Closure(): Person  $administrator  who chooses the models
     */
    public function __construct(private readonly Acting $acting, private readonly Closure $administrator) {}

    /**
     * Makes this task answer every request with this text, or, for a request
     * with a schema, with this data; and, for a task that searches the web,
     * these pages as its sources.
     *
     * @param  array<string, mixed>|null  $data
     * @param  list<AiSource>  $sources
     */
    public function answer(string $task, ?string $text = null, ?array $data = null, array $sources = []): self
    {
        if (($text === null) === ($data === null)) {
            Assert::fail('ai()->answer() takes a text, or data for a request with a schema, never both or neither.');
        }

        return $this->set($task, ['text' => $text, 'data' => $data, 'sources' => $sources]);
    }

    /**
     * Makes this task fail every request with this reason, one the AI service
     * gives: `unavailable`, `rate-limited`, `refused`, `invalid-output`,
     * `timeout` or `search-off`. The reasons Teme gives itself, such as
     * `no-permission`, come from the door: arrange them as they are on a site.
     */
    public function refuse(string $task, string $reason = 'refused'): self
    {
        $failure = AiFailureType::tryFrom($reason);

        if ($failure === null) {
            Assert::fail("\"{$reason}\" isn't a reason the AI service gives; those are ".implode(', ', array_column(AiFailureType::cases(), 'value')).'. Teme\'s own refusals come from the door.');
        }

        return $this->set($task, $failure);
    }

    /**
     * Returns every request sent, oldest first, or only those for this task.
     * One the door refused was never sent.
     *
     * @return list<AskedAi>
     */
    public function asked(?string $task = null): array
    {
        // Core records each request it sent, in order, with whom it was for and what it was about.
        $records = AiActivity::query()->where('provider', self::KEY)->orderBy('created_at')->orderBy('id')->get()->values();
        $asked = [];

        foreach ($this->requests as $number => $request) {
            $record = $records->get($number);

            if ($task === null || $request->model === $task) {
                $asked[] = new AskedAi(
                    $request->model,
                    $record?->plugin,
                    str_replace("\n\n".AiPrompt::FENCE_RULE, '', $request->messages[0]->text),
                    self::inputs($request->messages[1]->text ?? ''),
                    $request->schema,
                    $request->maxOutputTokens,
                    $request->timeoutSeconds,
                    $request->maxSearches,
                    $record?->user_id === null ? null : (string) $record->user_id,
                    $record?->subject_id === null ? null : (string) $record->subject_id,
                );
            }
        }

        return $asked;
    }

    /**
     * Fails the test if anything was asked.
     */
    public function assertNothingAsked(): void
    {
        Assert::assertSame([], array_map(fn (AiRequest $request): string => $request->model, $this->requests), 'Expected nothing asked of the AI.');
    }

    /**
     * Chooses this fake's model for each answered task the enabled plugins
     * declare, through UpdateSettings, as an administrator does. The kit calls
     * it when a plugin is enabled.
     *
     * @internal
     */
    public function choose(): void
    {
        $registry = app(SettingsRegistry::class);
        // Built once a process: a plugin enabled since adds its rows only when it is built again.
        $registry->replace(app(AiSettings::class)->group());
        $values = [];

        foreach (app(PluginAiTasks::class)->enabled() as $code => $plugin) {
            foreach ($plugin['tasks'] as $task) {
                if (isset($this->answers[$task->id])) {
                    $values[PluginAiSection::modelKey((string) $code, $task->id)] = self::KEY.':'.$task->id;
                }
            }
        }

        $form = $values === [] ? null : app(SettingsForm::class)->find(AiSettings::KEY);

        if ($form === null || array_all($values, fn (string $model, string $key): bool => ($form['values'][$key] ?? null) === $model)) {
            return;
        }

        $by = ($this->administrator)();
        $this->acting->as($by, fn (): mixed => app(UpdateSettings::class)->execute(
            new UpdateSettingsInput(AiSettings::KEY, $values, [], [], $form['version'], (string) $by->id, 'human', []),
        ), 'Choosing the test\'s AI model');
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'The test\'s AI';
    }

    public function ready(): bool
    {
        return true;
    }

    /**
     * One model for each task answered, named after it, which is how a request says what it is for.
     */
    public function models(): array
    {
        return array_map(
            fn (string $task): AiModel => new AiModel($task, $task, [AiCapability::Text, AiCapability::ImagesIn, AiCapability::StructuredOutput, AiCapability::WebSearch]),
            array_map(strval(...), array_keys($this->answers)),
        );
    }

    public function complete(AiRequest $request): AiResult
    {
        $this->requests[] = $request;
        $answer = $this->answers[$request->model];

        if ($answer instanceof AiFailureType) {
            throw match ($answer) {
                AiFailureType::Unavailable => AiFailure::unavailable(),
                AiFailureType::RateLimited => AiFailure::rateLimited(),
                AiFailureType::Refused => AiFailure::refused(),
                AiFailureType::InvalidOutput => AiFailure::invalidOutput(),
                AiFailureType::Timeout => AiFailure::timedOut(),
                AiFailureType::SearchOff => AiFailure::searchOff(),
            };
        }

        // A service asked for data answers data, or its answer is no use; asked for text, it answers text.
        if (($request->schema === null) !== ($answer['data'] === null)) {
            throw AiFailure::invalidOutput();
        }

        return new AiResult(
            $request->model,
            new AiUsage(100, 50, searches: $request->maxSearches > 0 && $answer['sources'] !== [] ? 1 : 0),
            0,
            $answer['text'],
            $answer['data'],
            $request->maxSearches > 0 ? $answer['sources'] : [],
        );
    }

    /**
     * @param  AiFailureType|array{text: string|null, data: array<string, mixed>|null, sources: list<AiSource>}  $answer
     */
    private function set(string $task, AiFailureType|array $answer): self
    {
        $new = ! isset($this->answers[$task]);
        $this->answers[$task] = $answer;

        if ($new) {
            $this->choose();
        }

        return $this;
    }

    /**
     * The inputs as the plugin gave them, read back from the elements core puts each in.
     *
     * @return array<string, string>
     */
    private static function inputs(string $message): array
    {
        preg_match_all('~<input name="([a-z_]+)">(.*?)</input>~s', $message, $found, PREG_SET_ORDER);
        $inputs = [];

        foreach ($found as [, $name, $value]) {
            $inputs[$name] = str_replace(['&lt;', '&gt;'], ['<', '>'], $value);
        }

        return $inputs;
    }
}
