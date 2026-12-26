<?php

/**
 * The button beside a field of a plugin's form (docs/guides/developers/plugins/form-layout.md):
 * what is typed goes to the plugin, and its one sentence comes back as JSON.
 *
 * @package Teme
 * @since   4.2.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Admin;

use App\Domain\Plugins\Operations\Input\PressFieldButtonInput;
use App\Domain\Plugins\Operations\PressFieldButton;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Teme\Contracts\Admin\FieldAnswer;

final class PluginFieldButtonController
{
    public function __invoke(Request $request, string $code, PressFieldButton $press): JsonResponse
    {
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values', []);

        /** @var FieldAnswer $answer */
        $answer = $press->execute(new PressFieldButtonInput(
            code: $code,
            form: $request->string('form')->toString(),
            field: $request->string('field')->toString(),
            values: $values,
            actorId: (string) $request->user()?->getAuthIdentifier(),
        ));

        return response()->json(['good' => $answer->good, 'text' => $answer->text]);
    }
}
