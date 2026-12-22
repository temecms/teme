<?php

/**
 * Fills in a plugin's own values on an item an import brought, where it has
 * none yet: on its draft and its published version as they stand, with no
 * new revision, so a published item gains no unpublished changes.
 *
 * @package Teme
 * @since   2.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Operations;

use App\Domain\Cache\Footprints;
use App\Domain\Contents\Models\Content;
use App\Domain\Contents\SearchText;
use App\Domain\Import\Operations\Concerns\AuthorizesImports;
use App\Domain\Import\Operations\Input\FillImportedValuesInput;
use App\Domain\Plugins\Seo\PluginSearchFields;
use App\Domain\Plugins\Seo\SeoDeclarations;
use App\Domain\Support\Operations\BaseOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Cache\CacheKeysFor;
use Teme\Contracts\Operations\OperationInput;

final class FillImportedValues extends BaseOperation
{
    use AuthorizesImports;

    public function __construct(private readonly PluginSearchFields $plugins) {}

    protected function authorize(OperationInput $input): void
    {
        $this->authorizeImporter($input->actorId());
    }

    protected function validate(OperationInput $input): void {}

    /**
     * Returns whether any value was filled in.
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var FillImportedValuesInput $input */
        $content = Content::withTrashed()->lockForUpdate()->findOrFail($input->contentId);
        $key = SeoDeclarations::fieldsKey($input->code);

        if (! array_key_exists($key, $this->plugins->for((string) $content->type))) {
            throw ValidationException::withMessages(['own' => __('This plugin keeps no values of its own on a :type.', ['type' => $content->type])]);
        }

        $filled = [];

        foreach (DB::table('content_revisions')->whereIn('id', array_unique(array_filter([$content->working_revision_id, $content->published_revision_id])))->get(['id', 'fields']) as $revision) {
            $fields = (array) json_decode((string) $revision->fields, true);
            $held = PluginSearchFields::valuesOf($input->code, $fields);
            $kept = $this->plugins->validate((string) $content->type, [$key => [...$input->own, ...$held]], [$key => $held])[$key] ?? [];

            if ($kept !== $held) {
                DB::table('content_revisions')->where('id', $revision->id)->update(['fields' => json_encode([...$fields, $key => $kept], JSON_THROW_ON_ERROR)]);
                $filled[] = (string) $revision->id;
            }
        }

        // A value may be in the page's head, and its words in the site's search.
        if ($content->published_revision_id !== null && in_array((string) $content->published_revision_id, $filled, true) && ! $content->trashed()) {
            SearchText::sync($content->refresh());
            $this->purgeAfterCommit(new CacheKeysFor(CacheKeysFor::CONTENT, (string) $content->id, Footprints::contents([$content])[(string) $content->id] ?? []));
        }

        return $filled !== [];
    }
}
