<?php

declare(strict_types=1);

use App\Domain\Cache\SignedInMarker;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

uses(RefreshDatabase::class);

it('marks the browser at sign-in, with a session cookie signed with the site\'s key, which core\'s script may read (D6, I-465)', function (): void {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $cookie = $response->getCookie(SignedInMarker::COOKIE, decrypt: false);

    expect($cookie?->getValue())->toMatch('/^'.$user->id.'\.\d+\.[A-Za-z0-9_-]+$/')
        ->and($cookie?->getExpiresTime())->toBe(0)
        ->and($cookie?->isHttpOnly())->toBeFalse()
        ->and($cookie?->getSameSite())->toBe('lax');
});

it('clears the marker at sign-out', function (): void {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertCookieExpired(SignedInMarker::COOKIE);
});

it('marks a browser a remember-me cookie signs in again', function (): void {
    event(new Login('web', User::factory()->create(), true));

    expect(Cookie::queued(SignedInMarker::COOKIE)?->getValue())->toMatch('/^\d+\.\d+\.[A-Za-z0-9_-]+$/');
});

/**
 * A request for the host carrying this marker value.
 */
function markedRequest(string $value, string $host = 'shop.example'): Request
{
    return Request::create('http://'.$host.'/', 'GET', [], [SignedInMarker::COOKIE => $value]);
}

it('trusts a marker this site signed for the person, host and time, and nothing else', function (): void {
    $marker = SignedInMarker::make(7, 3600, 'shop.example');
    [$person, $ends, $signature] = explode('.', $marker);

    expect(SignedInMarker::valid(markedRequest($marker)))->toBeTrue()
        ->and(SignedInMarker::valid(markedRequest('1')))->toBeFalse()
        ->and(SignedInMarker::valid(markedRequest($marker, 'other.example')))->toBeFalse()
        ->and(SignedInMarker::valid(markedRequest('8.'.$ends.'.'.$signature)))->toBeFalse()
        ->and(SignedInMarker::valid(markedRequest($person.'.'.($ends + 86_400).'.'.$signature)))->toBeFalse()
        ->and(SignedInMarker::valid(markedRequest($person.'.'.$ends.'.forged')))->toBeFalse()
        ->and(SignedInMarker::valid(Request::create('http://shop.example/')))->toBeFalse();
});

it('trusts no marker once it has ended, or one that outlasts the longest a sign-in does', function (): void {
    $marker = SignedInMarker::make(7, 60, 'shop.example');
    $long = SignedInMarker::make(7, SignedInMarker::LONGEST_SECONDS + 3600, 'shop.example');

    expect(SignedInMarker::valid(markedRequest($long)))->toBeFalse();

    $this->travel(2)->minutes();

    expect(SignedInMarker::valid(markedRequest($marker)))->toBeFalse();
});

it('trusts no marker signed with another key', function (): void {
    $marker = SignedInMarker::make(7, 3600, 'shop.example');

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    expect(SignedInMarker::valid(markedRequest($marker)))->toBeFalse();
});
