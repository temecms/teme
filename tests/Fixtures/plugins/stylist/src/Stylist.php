<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Stylist;

use RuntimeException;
use Teme\Contracts\Admin\AnswersFieldButtons;
use Teme\Contracts\Admin\FieldAnswer;
use Teme\Contracts\Admin\HasPluginArea;
use Teme\Contracts\Admin\PageRequest;
use Teme\Contracts\Admin\PluginArea;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\Plugin;

/**
 * A fixture plugin whose forms use every way a form can look. It remembers what
 * each button was given in $asked.
 */
final class Stylist implements AnswersFieldButtons, HasPluginArea, Plugin
{
    /** @var list<array{form: string, field: string, values: array<string, mixed>, person: string}> */
    public static array $asked = [];

    public function register(Hooks $hooks): void {}

    public function pluginArea(): PluginArea
    {
        return new StylistArea;
    }

    public function fieldButton(string $form, string $field, array $values, PageRequest $request): FieldAnswer
    {
        self::$asked[] = ['form' => $form, 'field' => $field, 'values' => $values, 'person' => $request->personId];

        return match (true) {
            $field === 'api_key' && ($values['api_key'] ?? '') === 'broken' => throw new RuntimeException('The service is gone.'),
            $field === 'api_key' && ($values['api_key'] ?? '') === '' => FieldAnswer::bad('Type a key first.'),
            $field === 'api_key' => FieldAnswer::good('Connected as <b>'.(string) ($values['account'] ?? '').'</b>.'),
            $field === 'partners.kind' => FieldAnswer::good('Found the '.(string) ($values['kind'] ?? '').' '.(string) ($values['name'] ?? '').'.'),
            default => FieldAnswer::good(str_word_count((string) ($values['words'] ?? '')).' words.'),
        };
    }
}
