<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Inserts;

use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Insertions\ArticleFacts;
use Teme\Contracts\Insertions\Insertion;
use Teme\Contracts\Insertions\InsertionContributor;
use Teme\Contracts\Insertions\Position;
use Teme\Contracts\Plugins\Plugin;

/**
 * Places a marked block after the second paragraph of every article.
 */
final class Inserts implements InsertionContributor, Plugin
{
    /** @var list<Insertion>|null what it gives in place of its own; null for its own */
    public static ?array $gives = null;

    public function register(Hooks $hooks): void
    {
        //
    }

    public function precedence(): string
    {
        return 'plugin';
    }

    public function insertions(ArticleFacts $article): array
    {
        return self::$gives ?? [
            new Insertion('inserts.after-2', Position::afterParagraph(2), '<div data-test="insertion">Inserted</div>'),
        ];
    }
}
