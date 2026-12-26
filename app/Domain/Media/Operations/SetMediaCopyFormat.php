<?php

/**
 * Sets the Copies in setting (issue 1012) for the operator at the shell,
 * which Settings' own Operation, a person's, can't be: teme:media:regenerate
 * --format changes it before it remakes the copies. A person changes it on
 * Settings › Uploads and images instead.
 *
 * @package Teme
 * @since   1.20.1
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Media\Operations;

use App\Domain\Media\MediaCopyFormat;
use App\Domain\Media\Operations\Input\SetMediaCopyFormatInput;
use App\Domain\Settings\SettingsWrite;
use App\Domain\Settings\SettingsWriter;
use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Domain\Users\Actors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Teme\Contracts\Operations\OperationInput;

final class SetMediaCopyFormat extends BaseOperation
{
    public function __construct(private Actors $actors, private SettingsWriter $writer) {}

    protected function authorize(OperationInput $input): void
    {
        $actorId = $input->actorId();

        if ($actorId === null ? ! Operator::isPresent() : $this->actors->find($actorId)?->can(RegenerateMediaCopies::ABILITY) !== true) {
            throw new AuthorizationException('Not permitted to change how copies are made.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        /** @var SetMediaCopyFormatInput $input */
        if (! array_key_exists($input->format, MediaCopyFormat::choices())) {
            throw ValidationException::withMessages(['format' => __('This server can’t make copies in that format. Use webp, original or avif where it can.')]);
        }
    }

    protected function perform(OperationInput $input): null
    {
        /** @var SetMediaCopyFormatInput $input */
        $this->writer->write(new SettingsWrite('media', ['copy_format' => $input->format], actorId: $input->actorId(), origin: $input->actorId() === null ? 'system' : 'human'));

        return null;
    }
}
