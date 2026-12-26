<?php

/**
 * A plugin whose settings or record forms hold a button beside a field, such as
 * Test it: Core sends what is typed and shows the plugin's answer under the field
 * (docs/guides/developers/plugins/form-layout.md).
 *
 * @package Teme
 * @since   1.37.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Admin;

/**
 * Answers the buttons a plugin puts beside its own fields. The plugin's main class
 * implements it. Core asks it only for a button its manifest declares, and only
 * after checking the person may change the form.
 *
 * @since 1.37.0
 */
interface AnswersFieldButtons
{
    /**
     * The answer to one button. What is typed isn't saved and hasn't been checked.
     * One that throws shows a line saying the button couldn't answer.
     *
     * @param  string  $form  `settings`, or the area record's id
     * @param  string  $field  the field's key; inside a repeater, `repeater.field`
     * @param  array<string, mixed>  $values  what the form holds now, by key; inside a repeater, that item's. A secret is here only when a new one is typed.
     *
     * @since 1.37.0
     */
    public function fieldButton(string $form, string $field, array $values, PageRequest $request): FieldAnswer;
}
