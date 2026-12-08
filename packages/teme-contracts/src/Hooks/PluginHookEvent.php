<?php

/**
 * Another plugin announced one of the hooks it declares: heard by a plugin
 * that holds hooks.listen-plugins, for every plugin at once.
 *
 * @package Teme
 * @since   1.20.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Contracts\Hooks;

/**
 * Another plugin announced one of the notification hooks it declares under
 * `contributes.hooks`. A plugin that holds hooks.listen-plugins hears every one
 * with `Hooks::on('plugin:*', …)` (or by this class), so it needs no
 * subscription per plugin. Only notifications reach it, never a transform or
 * a collect, and only the plain values the hook declares. Sent after the
 * change is saved.
 *
 * @since 1.20.0
 */
#[HookContract(capability: 'hooks.listen-plugins')]
final readonly class PluginHookEvent implements Notification
{
    /**
     * The name a plugin gives `Hooks::on()` to hear every plugin's announcements.
     *
     * @since 1.20.0
     */
    public const string ALL = 'plugin:*';

    /**
     * @param  string  $plugin  the announcing plugin's code
     * @param  string  $hook  the hook's short name, as the plugin declares it
     * @param  array<string, mixed>  $payload  the hook's public values, as plain values
     *
     * @since 1.20.0
     */
    public function __construct(
        public string $plugin,
        public string $hook,
        public array $payload = [],
    ) {}
}
