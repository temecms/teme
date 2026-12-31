<?php

/**
 * Keeps what a newer release says of itself (issue 1918), its pictures apart
 * from its words; a file that couldn't be had, or breaks a rule, counts as a
 * try. The operator only, as RecordReleaseCheck.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Updates\Operations;

use App\Domain\Support\Operations\BaseOperation;
use App\Domain\Support\Security\Operator;
use App\Domain\Updates\Operations\Input\RecordReleaseWordsInput;
use App\Domain\Updates\WhatsNew\WordsFormat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Operations\OperationInput;

final class RecordReleaseWords extends BaseOperation
{
    protected function authorize(OperationInput $input): void
    {
        if ($input->actorId() !== null || ! Operator::isPresent()) {
            throw new AuthorizationException('Only the operator records what a release says.');
        }
    }

    protected function validate(OperationInput $input): void
    {
        // A file that breaks a rule is no error of this site's: it is recorded as a try.
    }

    /**
     * @return bool whether the words are kept
     */
    protected function perform(OperationInput $input): bool
    {
        /** @var RecordReleaseWordsInput $input */
        $read = $input->contents === null ? null : WordsFormat::fromFile($input->version, $input->contents);
        $row = DB::table('teme_release_words')->where('version', $input->version);

        if ($read === null) {
            $row->increment('tries');

            return false;
        }

        return $row->update([
            'words' => json_encode($read['words'], JSON_THROW_ON_ERROR),
            'pictures' => json_encode(array_map(fn (?string $bytes): ?string => $bytes === null ? null : base64_encode($bytes), $read['pictures']), JSON_THROW_ON_ERROR),
        ]) === 1;
    }
}
