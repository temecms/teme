<?php

declare(strict_types=1);

use App\Domain\Security\Gates\AddressRanges;
use App\Domain\Security\Gates\GateFile;
use App\Domain\Security\Gates\GatePaths;
use App\Domain\Security\Gates\GateRuleSets;
use App\Domain\Security\Gates\RequestGate;
use Illuminate\Support\Facades\File;
use Teme\Contracts\Security\GateRuleSet;

it('finds an address inside merged ranges of either family, and none outside', function (): void {
    $packed = AddressRanges::pack(array_map(AddressRanges::parse(...), [
        '203.0.113.0/25', '203.0.113.128/25', '198.51.100.7', '10.0.0.0/8', '2001:db8::/32', '::ffff:192.0.2.1',
    ]));
    $has = fn (string $address): bool => AddressRanges::has((string) AddressRanges::bytes($address), $packed[strlen((string) AddressRanges::bytes($address)) === 4 ? 'v4' : 'v6']);

    expect(strlen($packed['v4']))->toBe(8 * 4)
        ->and($has('203.0.113.200'))->toBeTrue()
        ->and($has('203.0.114.0'))->toBeFalse()
        ->and($has('198.51.100.7'))->toBeTrue()
        ->and($has('198.51.100.8'))->toBeFalse()
        ->and($has('10.255.255.255'))->toBeTrue()
        ->and($has('9.255.255.255'))->toBeFalse()
        ->and($has('192.0.2.1'))->toBeTrue()
        ->and($has('::ffff:203.0.113.5'))->toBeTrue()
        ->and($has('2001:db8:ffff::1'))->toBeTrue()
        ->and($has('2001:db9::1'))->toBeFalse();
});

it('refuses what is not an address or a range', function (string $range): void {
    expect(fn () => AddressRanges::parse($range))->toThrow(InvalidArgumentException::class);
})->with(['example.com', '203.0.113.0/33', '203.0.113.0/x', '', '2001:db8::/129']);

it('reads a path as the router and the web server might', function (string $path, string $normal, string $scope): void {
    [$read] = GatePaths::normalise($path);

    expect($read)->toBe($normal)
        ->and(GatePaths::scope($read))->toBe($scope);
})->with([
    ['//admin', '/admin', 'admin'],
    ['/Admin/Users', '/admin/users', 'admin'],
    ['/index.php/admin', '/admin', 'admin'],
    ['/index.php/index.php/admin/login', '/admin/login', 'sign-in'],
    ['/%61dmin/login', '/admin/login', 'sign-in'],
    ['/blog/../admin', '/admin', 'admin'],
    ['/administrators', '/administrators', 'public'],
    ['/api', '/api', 'api'],
    ['/', '/', 'public'],
]);

it('checks an address against 50,000 ranges in under a millisecond', function (): void {
    $folder = sys_get_temp_dir().'/teme-gates-bench-'.getmypid().'-'.uniqid();
    config(['teme.gates.path' => $folder]);
    $ranges = [];

    for ($index = 0; $index < 50_000; $index++) {
        // A /24 every other /24, so none merges with the next.
        $ranges[] = long2ip(0x0B000000 + $index * 512).'/24';
    }

    try {
        GateFile::write(['gatekeeper' => GateRuleSets::compile(GateRuleSets::read(new GateRuleSet(deny: $ranges)), null)]);
        $set = GateFile::sets()['gatekeeper'];
        expect(strlen($set['deny4']))->toBe(50_000 * 8);
        $checks = 2_000;
        $started = hrtime(true);

        for ($index = 0; $index < $checks; $index++) {
            $address = (string) AddressRanges::bytes(long2ip(0x0B000000 + $index * 12_799 + 9));
            RequestGate::refused($set, $address, '4', null, 'mozilla/5.0', '/');
        }

        $each = (hrtime(true) - $started) / $checks / 1e6;
    } finally {
        File::deleteDirectory($folder);
    }

    expect($each)->toBeLessThan(1.0);
});
