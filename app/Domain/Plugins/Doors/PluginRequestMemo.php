<?php

/**
 * A plugin's RequestMemo (issue 946): it holds only the plugin's code, and
 * keeps its values in this request's RequestMemos, asked for at each call,
 * so the plugin object a long-lived process keeps never holds them.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace App\Domain\Plugins\Doors;

use App\Domain\Plugins\RequestMemos;
use Closure;
use Teme\Contracts\Support\RequestMemo;

final readonly class PluginRequestMemo implements RequestMemo
{
    public function __construct(private string $code) {}

    public function remember(string $key, Closure $make): mixed
    {
        return app(RequestMemos::class)->remember($this->code, $key, $make);
    }
}
