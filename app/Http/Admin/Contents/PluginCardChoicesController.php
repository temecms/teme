<?php

/**
 * The options a plugin's card offers for one of its choice fields, asked by
 * the editor while someone who may edit the item fills the card in.
 *
 * @package Teme
 * @since   1.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin\Contents;

use App\Domain\Cards\Plugin\Queries\PluginCardChoices;
use App\Domain\Contents\Models\Content;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The options a plugin's card offers for one of its choice fields
 * (docs/guides/developers/plugins/cards.md): a read, for people who may
 * edit the item the card is in, a theme's region or an article; 404 for a
 * card no running plugin offers there.
 */
final class PluginCardChoicesController extends Controller
{
    public function __invoke(Request $request, string $content, string $card, string $field, PluginCardChoices $choices): JsonResponse
    {
        $item = Content::query()->findOrFail($content);
        Gate::authorize('update', $item);

        $options = $choices->for($item, $card, $field, (string) $request->query('q', ''));

        abort_if($options === null, 404);

        return response()->json(['choices' => $options]);
    }
}
