<?php

/**
 * Which plugins' tools exist, and who may run each (issue 785).
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use App\Domain\Plugins\FoundPlugin;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\ManifestText;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use App\Domain\Users\Actors;
use App\Domain\Users\Roles;
use App\Models\User;
use Teme\Contracts\Plugins\Capability;
use Teme\Contracts\Tools\HasTools;
use Teme\Contracts\Tools\ToolHandler;
use Throwable;

/**
 * The tools of every enabled plugin granted tools, read from the records and
 * manifests each time, each with its handler while the plugin runs here.
 * A tool that names a permission is for whoever holds it; one that names
 * none is for administrators only. Holds nothing itself.
 */
final readonly class PluginTools
{
    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
        private LoadedPlugins $loaded,
        private Actors $actors,
    ) {}

    /**
     * Every tool of every enabled plugin granted tools, in the plugins' name
     * order, then declared order, its words in the admin's language.
     *
     * @return list<ToolPlugin>
     */
    public function all(): array
    {
        $locale = app()->getLocale();
        $tools = [];

        foreach ($this->records->enabled() as $record) {
            if (! in_array(Capability::Tools->value, (array) ($record->consent['capabilities'] ?? []), true)) {
                continue;
            }

            $found = $this->registry->find($record->name);
            $manifest = $found instanceof FoundPlugin ? $found->manifest : null;
            $declared = $manifest === null ? [] : DeclaredTool::all($manifest);

            if ($manifest === null || $declared === []) {
                continue;
            }

            $words = ManifestText::for($record->code);
            $handlers = $this->handlers($record->name);

            foreach ($declared as $tool) {
                $tools[] = new ToolPlugin(
                    name: $record->name,
                    code: $record->code,
                    plugin: $words->text($manifest->label(), $locale),
                    tool: new DeclaredTool(
                        id: $tool->id,
                        label: $words->text($tool->label, $locale),
                        description: $words->text($tool->description, $locale),
                        effect: $tool->effect,
                        destructive: $tool->destructive,
                        permission: $tool->permission,
                        ownPermissions: $tool->ownPermissions,
                        input: $tool->input,
                        output: $tool->output,
                    ),
                    handler: $handlers[$tool->id] ?? null,
                );
            }
        }

        return $tools;
    }

    /**
     * The one tool named, of an enabled plugin granted tools, or null.
     */
    public function find(string $code, string $tool): ?ToolPlugin
    {
        foreach ($this->all() as $found) {
            if ($found->code === $code && $found->tool->id === $tool) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The tools this person may run, in the order all() gives them.
     *
     * @return list<ToolPlugin>
     */
    public function forPerson(string $personId): array
    {
        $person = $this->actors->find($personId);

        return $person === null ? [] : array_values(array_filter($this->all(), fn (ToolPlugin $tool): bool => self::mayRun($person, $tool)));
    }

    /**
     * Whether this person may run the tool: they hold its permission, or,
     * for a tool that names none, they are an administrator.
     */
    public static function mayRun(User $person, ToolPlugin $tool): bool
    {
        $ability = $tool->ability();

        return $ability === null ? $person->hasRole(Roles::ADMINISTRATOR) : $person->can($ability);
    }

    /**
     * The handlers the running plugin hands over, by id; none when it isn't
     * running here or can't hand them over.
     *
     * @return array<string, ToolHandler>
     */
    private function handlers(string $name): array
    {
        $running = $this->loaded->running()[$name] ?? null;

        if (! $running instanceof HasTools) {
            return [];
        }

        try {
            return array_filter($running->tools(), OfferedTools::isHandler(...));
        } catch (Throwable) {
            return [];
        }
    }
}
