<?php

/**
 * A driver whose host cancels a deployment only when a person stops it.
 *
 * @package Teme
 * @since   2.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Updates;

/**
 * Implemented on the same class as UpdaterPlatform by a driver for which both are true: a deployment the host gives
 * as `DeploymentState::Cancelled` was stopped by a person, and one stopped before the release's own step ran left
 * the site, and the host's settings for it, as they were. Core then ends the update and never asks again. Without
 * it a cancelled deployment counts as a job the host lost, and core asks once more.
 *
 * @since 2.1.0
 */
interface CancelledByAPerson {}
