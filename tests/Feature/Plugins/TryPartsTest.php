<?php

/**
 * Plugins › Try the parts (issue 1789): on development sites only, for
 * whoever manages plugins.
 *
 * @package Teme
 * @since   next
 * @license MIT
 */

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
});

it('opens for whoever manages plugins on a development site, which offers it on Plugins', function (): void {
    $this->actingAs($this->admin)->get('/admin/_parts')->assertOk()->assertInertia(fn (Assert $page) => $page->component('plugins/try-parts'));
    $this->actingAs($this->admin)->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('tryParts', '/admin/_parts'));
    $this->actingAs(User::factory()->create()->assignRole('editor'))->get('/admin/_parts')->assertForbidden();
});

it('is nowhere on a live site, even where the route was registered', function (): void {
    $this->app['env'] = 'production';

    $this->actingAs($this->admin)->get('/admin/_parts')->assertNotFound();
    $this->actingAs($this->admin)->get('/admin/plugins')->assertInertia(fn (Assert $page) => $page->where('tryParts', null));
});
