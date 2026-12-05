<?php

/**
 * One tool a plugin's manifest declares under `contributes.tools` (issue 785).
 *
 * @package Teme
 * @since   1.17.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Tools;

use App\Domain\Plugins\Area\PluginPermissions;
use App\Domain\Plugins\Manifest;

/**
 * One tool a plugin's manifest declares: its id, words, effect, the
 * permission a person needs, and its input and output schemas.
 */
final readonly class DeclaredTool
{
    public const string READ = 'read';

    public const string WRITE = 'write';

    /**
     * @param  string|null  $permission  one of the plugin's own permission ids, a core permission, or null for administrators only
     * @param  list<string>  $ownPermissions  the plugin's declared permission ids
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $output
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public string $effect,
        public bool $destructive,
        public ?string $permission,
        public array $ownPermissions,
        public array $input,
        public array $output,
    ) {}

    /**
     * Whether it changes things, and so runs only after a preview.
     */
    public function writes(): bool
    {
        // Fails closed: anything but read is a tool that changes things (issue 785).
        return $this->effect !== self::READ;
    }

    /**
     * The permission a person needs, as Teme names it: the plugin's own,
     * prefixed with its code, or the core one; null when only administrators
     * may run it.
     */
    public function ability(string $code): ?string
    {
        if ($this->permission === null) {
            return null;
        }

        return in_array($this->permission, $this->ownPermissions, true) ? PluginPermissions::name($code, $this->permission) : $this->permission;
    }

    /**
     * The tools a manifest declares, in its order; none when the list's
     * shape is wrong, since the validator has refused it already.
     *
     * @return list<self>
     */
    public static function all(Manifest $manifest): array
    {
        $contributes = $manifest->contributes();
        $tools = $contributes['tools'] ?? null;

        if (! is_array($tools) || ! array_is_list($tools)) {
            return [];
        }

        $own = DeclaredTools::ownPermissions($contributes);
        $declared = [];

        foreach ($tools as $tool) {
            if (! is_array($tool) || ! is_string($tool['id'] ?? null) || ! is_array($tool['input'] ?? null) || ! is_array($tool['output'] ?? null)) {
                continue;
            }

            /** @var array<string, mixed> $input */
            $input = $tool['input'];
            /** @var array<string, mixed> $output */
            $output = $tool['output'];

            $declared[] = new self(
                id: $tool['id'],
                label: is_string($tool['label'] ?? null) ? $tool['label'] : $tool['id'],
                description: is_string($tool['description'] ?? null) ? $tool['description'] : '',
                effect: ($tool['effect'] ?? null) === self::READ ? self::READ : self::WRITE,
                destructive: ($tool['destructive'] ?? false) === true,
                permission: is_string($tool['permission'] ?? null) ? $tool['permission'] : null,
                ownPermissions: $own,
                input: $input,
                output: $output,
            );
        }

        return $declared;
    }
}
