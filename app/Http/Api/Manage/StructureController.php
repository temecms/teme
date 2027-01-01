<?php

/**
 * The management API's view of how the site is built (issue 1880): content
 * types, fields and taxonomies. SiteStructure asks for the ability and
 * judges what was sent.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Api\Manage;

use App\Domain\ManageApi\SiteStructure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StructureController
{
    public function show(Request $request, SiteStructure $structure): JsonResponse
    {
        return ManageAnswer::data($structure->read(ManageRequest::caller($request)));
    }

    public function storeType(Request $request, SiteStructure $structure): JsonResponse
    {
        return ManageAnswer::data($structure->createType(ManageRequest::caller($request), $request->json()->all()), 201);
    }

    public function updateType(Request $request, SiteStructure $structure, string $type): JsonResponse
    {
        return ManageAnswer::data($structure->updateType(ManageRequest::caller($request), $type, $request->json()->all()));
    }

    public function destroyType(Request $request, SiteStructure $structure, string $type): JsonResponse
    {
        return ManageAnswer::data($structure->deleteType(ManageRequest::caller($request), $type));
    }

    public function storeField(Request $request, SiteStructure $structure, string $type): JsonResponse
    {
        return ManageAnswer::data($structure->addField(ManageRequest::caller($request), $type, $request->json()->all()), 201);
    }

    public function updateField(Request $request, SiteStructure $structure, string $type, string $field): JsonResponse
    {
        return ManageAnswer::data($structure->updateField(ManageRequest::caller($request), $type, $field, $request->json()->all()));
    }

    public function destroyField(Request $request, SiteStructure $structure, string $type, string $field): JsonResponse
    {
        return ManageAnswer::data($structure->removeField(ManageRequest::caller($request), $type, $field));
    }

    public function restoreField(Request $request, SiteStructure $structure, string $type, string $field): JsonResponse
    {
        return ManageAnswer::data($structure->restoreField(ManageRequest::caller($request), $type, $field));
    }

    public function storeTaxonomy(Request $request, SiteStructure $structure): JsonResponse
    {
        return ManageAnswer::data($structure->createTaxonomy(ManageRequest::caller($request), $request->json()->all()), 201);
    }

    public function updateTaxonomy(Request $request, SiteStructure $structure, string $taxonomy): JsonResponse
    {
        return ManageAnswer::data($structure->updateTaxonomy(ManageRequest::caller($request), $taxonomy, $request->json()->all()));
    }

    public function destroyTaxonomy(Request $request, SiteStructure $structure, string $taxonomy): JsonResponse
    {
        return ManageAnswer::data($structure->deleteTaxonomy(ManageRequest::caller($request), $taxonomy));
    }
}
