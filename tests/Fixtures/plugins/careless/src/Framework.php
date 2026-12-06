<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

/**
 * Changes Laravel's shared state: rule 5.
 */
final class Framework
{
    public function change(): string
    {
        Config::set('app.name', 'Careless');
        config(['app.name' => 'Careless']);
        App::setLocale('fr');
        View::share('careless', true);
        URL::forceRootUrl('https://example.com');
        Event::listen('careless', fn () => null);
        app()->bind('careless', fn () => null);

        return (string) config('app.name').App::getLocale();
    }
}
