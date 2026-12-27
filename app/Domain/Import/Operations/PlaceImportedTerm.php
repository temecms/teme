<?php

/**
 * Puts one imported category under its WordPress parent (I-397), unless a
 * person moved it in Teme since the import last placed it (issue 1480), and
 * keeps on its map row where it was put. What it returns is what the run
 * says of a category left where it was; null when there is nothing to say.
 *
 * @package Teme
 * @since   4.10.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Concerns\LocksObjects;
use App\Domain\Import\Operations\Input\PlaceImportedTermInput;
use App\Domain\Import\Phases\ImportMessage;
use App\Domain\Import\Phases\SourceRef;
use App\Domain\Import\Phases\Terms\ImportedTerms;
use App\Domain\Import\Queries\ImportMap;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Taxonomy\Models\Term;
use App\Domain\Taxonomy\Operations\ImportTerm;
use App\Domain\Taxonomy\Operations\Input\ImportTermInput;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Teme\Contracts\Operations\OperationInput;

final class PlaceImportedTerm extends BaseOperation
{
    use AuthorizesImports;
    use LocksObjects;

    public function __construct(private readonly ImportMap $map, private readonly ImportedTerms $terms) {}

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void
    {
        /** @var PlaceImportedTermInput $input */
        if (! Str::isUlid($input->sourceId) || preg_match('/^-?\d{1,18}$/', $input->objectId) !== 1) {
            throw new InvalidArgumentException('Placing an imported category needs the site and the category’s WordPress ID.');
        }
    }

    protected function perform(OperationInput $input): ?ImportMessage
    {
        /** @var PlaceImportedTermInput $input */
        $ref = SourceRef::of('term', $input->objectId);
        $this->lockObject($input->sourceId, $ref);
        $entry = $this->map->entry($input->sourceId, $ref);
        $term = $entry?->teme_id === null ? null : Term::query()->find($entry->teme_id);

        if ($entry === null || $term === null) {
            return null;
        }

        $facts = $entry->facts;
        $said = ['term' => (int) $input->objectId];
        $parentId = $this->terms->byWordPressTerm($input->sourceId, (string) ($facts['taxonomy'] ?? ''), (int) ($facts['parent'] ?? 0));

        if ($parentId === null) {
            return $term->parent_id === null
                ? new ImportMessage('term.parent-missing', "“{$term->name}” sits under a category that wasn’t imported, so it’s at the top level here.", $said)
                : null;
        }

        if ($term->parent_id === $parentId) {
            // Placed by the terms phase, or by a release that kept no note of it.
            if (($facts['placed'] ?? null) !== $parentId) {
                $entry->forceFill(['facts' => [...$facts, 'placed' => $parentId]])->save();
            }

            return null;
        }

        if ($this->terms->movedHere($entry, $term)) {
            return new ImportMessage('term.moved-here', "“{$term->name}” was moved in Teme, so it stays where you put it.", $said);
        }

        try {
            app(ImportTerm::class)->execute(new ImportTermInput($term->taxonomy, $term->name, $term->slug, $term->description, $parentId, (string) $term->id, $input->actorId()));
        } catch (ValidationException $refused) {
            $reason = (string) (Arr::first(Arr::flatten($refused->errors())) ?? '');

            return new ImportMessage('term.parent-refused', "“{$term->name}” couldn’t be placed under its WordPress parent: {$reason}", $said);
        }

        $entry->forceFill(['facts' => [...$facts, 'placed' => $parentId]])->save();

        return null;
    }
}
