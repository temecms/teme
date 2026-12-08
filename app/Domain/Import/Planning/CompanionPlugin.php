<?php

/**
 * The Teme Companion plugin as Tools › Import names it: the version Teme expects, and where it is published (I-1711).
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Import\Planning;

final class CompanionPlugin
{
    /** The first version with the export API Teme reads. */
    public const string VERSION = '0.2.0';

    /**
     * The first version with the languages route, which brings a Polylang site's languages.
     *
     * @since 1.3.3
     */
    public const string LANGUAGES_VERSION = '0.3.0';

    /**
     * The first version that sends posts in the other statuses an editorial
     * plugin registers, and names every registered status in its site report.
     *
     * @since 1.19.2
     */
    public const string STATUSES_VERSION = '0.4.0';

    /**
     * The companion's download page: every release, with its zip to install.
     *
     * @since 1.19.2
     */
    public const string RELEASES = 'https://github.com/temecms/teme-companion/releases';
}
