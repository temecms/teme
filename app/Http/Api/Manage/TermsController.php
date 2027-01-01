<?php

/**
 * The management API's terms (issue 1880): adds, changes and removes them.
 * Checks each request's shape here and leaves the ability, the permission
 * and the write to TermActions.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\ManageApiProblem;
use App\Domain\ManageApi\TermActions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class TermsController
{
    public function store(Request $request, TermActions $terms, string $taxonomy): JsonResponse
    {
        $given = self::given($request, ['name', 'slug', 'parent', 'description', 'language']);

        return ManageAnswer::data($terms->create(ManageRequest::caller($request), $taxonomy, [...$given, 'name' => $given['name'] ?? '']), 201);
    }

    public function update(Request $request, TermActions $terms, string $taxonomy, string $term): JsonResponse
    {
        $given = self::given($request, ['name', 'slug', 'parent', 'description']);

        // Only a parent and a description can be taken away.
        foreach (['name', 'slug'] as $name) {
            if (array_key_exists($name, $given) && $given[$name] === null) {
                throw ManageApiProblem::invalid([$name => __(':name must be text.', ['name' => $name])]);
            }
        }

        /** @var array{name?: string, slug?: string, parent?: string|null, description?: string|null} $given */
        return ManageAnswer::data($terms->update(ManageRequest::caller($request), $taxonomy, $term, $given));
    }

    public function destroy(Request $request, TermActions $terms, string $taxonomy, string $term): JsonResponse
    {
        return ManageAnswer::data($terms->delete(ManageRequest::caller($request), $taxonomy, $term));
    }

    /**
     * What was sent of these, each a text or null.
     *
     * @param  list<string>  $names
     *
     * @return array<string, string|null>
     */
    private static function given(Request $request, array $names): array
    {
        $given = [];
        $refused = [];

        foreach ($names as $name) {
            if (! $request->exists($name)) {
                continue;
            }

            $value = $request->input($name);

            if ($value !== null && ! is_string($value)) {
                $refused[$name] = __(':name must be text.', ['name' => $name]);

                continue;
            }

            $given[$name] = $value;
        }

        if ($refused !== []) {
            throw ManageApiProblem::invalid($refused);
        }

        return $given;
    }
}
