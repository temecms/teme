<?php

declare(strict_types=1);

namespace Tests\Fixtures\Plugins\Careless;

use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Config as Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

/**
 * Changes Laravel's shared state: rule 5.
 */
final class Framework
{
    public function __construct(private Application $app) {}

    public function change(): string
    {
        Config::set('app.name', 'Careless');
        config(['app.name' => 'Careless']);
        App::setLocale('fr');
        View::share('careless', true);
        URL::forceRootUrl('https://example.com');
        Event::listen('careless', fn () => null);
        app()->bind('careless', fn () => null);
        Config::push('app.providers', 'Careless');
        Lang::setLocale('fr');
        Carbon::setLocale('fr');
        $this->app->bind('careless', fn () => null);
        app('config')->set('app.name', 'Careless');
        Settings::set('app.name', 'Careless');
        \Config::set('app.name', 'Careless');
        Local\Config::set('app.name', 'Careless');

        return (string) config('app.name').App::getLocale();
    }
}
