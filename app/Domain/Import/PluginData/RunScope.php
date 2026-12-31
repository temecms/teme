<?php

/**
 * What a plugin's importer may ask of the run it is part of: what core's
 * import made of WordPress's posts and people, read from the import map
 * (I-332), and whether the run is a catch-up. It writes nothing.
 *
 * @package Teme
 * @since   1.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\PluginData;

use App\Domain\Contents\Models\Content;
use App\Domain\Hooks\Payloads;
use App\Domain\Import\ImportRunKind;
use App\Domain\Import\Operations\FillImportedValues;
use App\Domain\Import\Operations\Input\FillImportedValuesInput;
use App\Domain\Import\Phases\ImportContext;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Taxonomy\Models\Term;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\WriteRefused;
use Teme\Contracts\Import\ImportScope;

final readonly class RunScope implements ImportScope
{
    public function __construct(private ImportContext $context, private ImportMap $map, private string $code) {}

    public function itemFor(int $sourcePostId): ?ItemRef
    {
        $id = $this->map->temeId($this->context->sourceId, SourceRef::of('post', $sourcePostId));
        $content = $id === null ? null : Content::query()->find($id);

        return $content === null ? null : Payloads::item($content);
    }

    public function personFor(int $sourceUserId): ?string
    {
        $id = $this->map->temeId($this->context->sourceId, SourceRef::of('user', $sourceUserId));

        // Still here, as itemFor() and termFor() ask: a person can be deleted between two imports (issue 1565).
        return $id !== null && User::query()->whereKey($id)->exists() ? $id : null;
    }

    public function termFor(string $taxonomy, int $sourceTermId): ?string
    {
        $id = $this->map->temeId($this->context->sourceId, SourceRef::of('term', $sourceTermId));

        return $id !== null && Term::query()->whereKey($id)->where('taxonomy', $taxonomy)->exists() ? $id : null;
    }

    public function personId(): string
    {
        return $this->context->actorId() ?? throw new WriteRefused('This import runs as the server’s operator, who is not a person a plugin can write for. Start it from the admin.');
    }

    public function fillOwn(int $sourcePostId, array $own): bool
    {
        $id = $this->map->temeId($this->context->sourceId, SourceRef::of('post', $sourcePostId));

        if ($id === null || ! Content::withTrashed()->whereKey($id)->exists()) {
            throw new WriteRefused('The import didn’t bring that post.');
        }

        try {
            return app(FillImportedValues::class)->execute(new FillImportedValuesInput($id, $this->code, $own, $this->context->actorId()));
        } catch (ValidationException $refused) {
            throw new WriteRefused(collect($refused->errors())->flatten()->implode(' '), previous: $refused);
        }
    }

    public function isCatchUp(): bool
    {
        return $this->context->kind === ImportRunKind::CatchUp;
    }
}
