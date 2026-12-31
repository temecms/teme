<?php

/**
 * Where an app registers itself before its person signs in (issue 1880), as
 * the standard asks. Registering gives it nothing: a person still has to
 * allow it. An app on a person's own computer or phone may be sent back
 * through an address only it answers, whatever that is called, but never
 * through one a browser runs or reads itself.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Http\Mcp;

use Laravel\Mcp\Server\Http\Controllers\OAuthRegisterController;

final class RegisterAppController extends OAuthRegisterController
{
    /** What a browser would run, read or open itself instead of handing it to an app. */
    private const array NEVER = ['javascript', 'data', 'vbscript', 'file', 'blob', 'about', 'view-source', 'filesystem', 'ftp', 'ws', 'wss', 'mailto', 'tel', 'sms'];

    protected function isValidRedirectUri(string $value): bool
    {
        if (preg_match('/^([a-z][a-z0-9+.-]*):[\x21-\x7e]+$/iD', $value, $match) !== 1) {
            return false;
        }

        return match (strtolower($match[1])) {
            'https' => parent::isValidRedirectUri($value),
            // Without encryption, only to the person's own computer.
            'http' => $this->isLocalhostUrl($value),
            default => ! in_array(strtolower($match[1]), self::NEVER, true),
        };
    }
}
