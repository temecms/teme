<?php

/**
 * The plugin that is the site's consent provider, if one is enabled: the one
 * whose manifest declares `contributes.consent` with `provider` true and
 * whose owner agreed to site.consent. While there is one, core holds the
 * scripts marked with a kind of consent until the provider's own script
 * grants the kind; with none, nothing is held and every script runs as it
 * always did (docs/guides/developers/plugins/consent.md).
 *
 * @package Teme
 * @since   1.22.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\Consent;

use App\Domain\Plugins\Consent\DeclaredConsent;
use App\Domain\Plugins\Models\PluginRecord;
use App\Domain\Plugins\PluginRecords;
use App\Domain\Plugins\PluginRegistry;
use Teme\Contracts\Insertions\ConsentKind;
use Teme\Contracts\Plugins\Capability;

final readonly class ConsentProvider
{
    public function __construct(
        private PluginRecords $records,
        private PluginRegistry $registry,
    ) {}

    /**
     * The names of the enabled plugins that are consent providers, in name order; one at most when the site is
     * healthy, as enabling a second is refused.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->among($this->records->enabled());
    }

    /**
     * The names, in name order, of those of these plugin records that are enabled consent providers: the
     * enable operation's own check, made on the rows it holds locked.
     *
     * @param  list<PluginRecord>  $records
     *
     * @return list<string>
     */
    public function among(array $records): array
    {
        $names = [];

        foreach ($records as $record) {
            if ($record->state !== PluginRecord::ENABLED) {
                continue;
            }

            $consent = (array) $record->consent;
            $granted = array_values(array_filter((array) ($consent['capabilities'] ?? []), is_string(...)));
            $manifest = $this->registry->all()[(string) $record->name]->manifest ?? null;

            if ($manifest !== null && in_array(Capability::SiteConsent->value, $granted, true) && DeclaredConsent::isProvider($manifest->contributes())) {
                $names[] = (string) $record->name;
            }
        }

        sort($names);

        return $names;
    }

    /**
     * Whether the site has a consent provider, so marked scripts are held.
     */
    public function active(): bool
    {
        return $this->names() !== [];
    }

    /**
     * Whether a script of this kind waits for the reader's consent now: a provider is enabled and the kind is
     * one a reader decides. A script with no kind, or `necessary`, never waits.
     */
    public function holds(?string $kind): bool
    {
        return $kind !== null && $kind !== ConsentKind::Necessary->value && ConsentKind::tryFrom($kind) !== null && $this->active();
    }
}
