<?php

/**
 * A person an item credits, as a page shows them.
 *
 * @package Teme
 * @since   0.7.0-alpha.2
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Site\ViewModels;

use App\Domain\Comments\CommentPicture;
use App\Domain\People\PublicProfiles;

/**
 * A person an item credits, as a page shows them.
 */
final class Person
{
    /**
     * @param  string  $name  the author's name
     * @param  string  $url  the address of their author page, site-relative; `''` when they have none
     * @param  string|null  $bio  the bio they wrote, or null
     * @param  array{url: string, alt: string}|null  $picture  their picture, the one they uploaded or else their Gravatar when Settings › Sign-in chooses it, as an address on this site and its alt text; null for none, and for a person with no account, when a theme draws their initials
     * @param  int|null  $account  their account, whose profile is read when a template asks; null for a person with none
     */
    public function __construct(
        public readonly string $name,
        public readonly string $url,
        public readonly ?string $bio,
        public readonly ?array $picture = null,
        private readonly ?int $account = null,
    ) {}

    /**
     * Their initials, to draw where they have no picture, such as LB for Ludwig van Beethoven: the first letter of the first word and of the last, as beside a comment.
     *
     * @since next
     */
    public string $initials {
        get => CommentPicture::initials($this->name);
    }

    /**
     * Their role line, such as "Senior reporter", when they filled it; null otherwise, and for a person with no account. Read the first time a template asks for anyone's, for everyone the page credits at once.
     *
     * @since next
     */
    public ?string $role {
        get => $this->account === null ? null : app(PublicProfiles::class)->of($this->account)['role'];
    }

    /**
     * Their coverage line, what they write about, when they filled it; null otherwise. Read as `role` is.
     *
     * @since next
     */
    public ?string $coverage {
        get => $this->account === null ? null : app(PublicProfiles::class)->of($this->account)['coverage'];
    }

    /**
     * The links they chose to show, at most six; none for a person with no account. Read as `role` is.
     *
     * @var list<ProfileLink>
     *
     * @since next
     */
    public array $links {
        get => $this->account === null ? [] : app(PublicProfiles::class)->of($this->account)['links'];
    }
}
