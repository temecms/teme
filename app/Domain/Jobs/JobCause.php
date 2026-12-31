<?php

/**
 * Why a job began (issue 2009). The person a job runs as is another matter:
 * a plugin's schedule runs as the administrator who agreed to the plugin,
 * who never asked for this run.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Jobs;

enum JobCause: string
{
    /** A person asked for it, or the server's own command did. */
    case Asked = 'asked';

    /** A plugin's schedule was due, or a run of one queued more. */
    case Schedule = 'schedule';

    /** A plugin queued it by itself, as when it hears that something was published. */
    case Plugin = 'plugin';
}
