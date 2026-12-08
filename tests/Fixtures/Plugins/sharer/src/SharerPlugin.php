<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Sharer;

use RuntimeException;
use Teme\Contracts\Hooks\Hooks;
use Teme\Contracts\Plugins\ActionAnswer;
use Teme\Contracts\Plugins\ActionRequest;
use Teme\Contracts\Plugins\HandlesActions;
use Teme\Contracts\Plugins\Plugin;

/**
 * A plugin that answers the actions it offers, and keeps each request it
 * was called with, so a test can tell whether core ever called it.
 */
final class SharerPlugin implements HandlesActions, Plugin
{
    /** @var list<ActionRequest> */
    public array $handled = [];

    public function register(Hooks $hooks): void {}

    public function handle(ActionRequest $request): ActionAnswer
    {
        $this->handled[] = $request;

        return match ($request->action) {
            'explode' => throw new RuntimeException('Sharer fell over.'),
            'big' => ActionAnswer::accepted(['text' => str_repeat('x', 5000)]),
            'slow' => ActionAnswer::accepted(),
            'share-item' => $request->payload['itemId'] === 'locked' ? ActionAnswer::refused('That item is locked.') : ActionAnswer::accepted(['queued' => count($request->payload['channels'])]),
            default => ActionAnswer::accepted(),
        };
    }
}
