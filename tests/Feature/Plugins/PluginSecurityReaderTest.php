<?php

declare(strict_types=1);

use App\Domain\Plugins\Doors\PluginDoors;
use App\Domain\Plugins\Doors\PluginSecurityLines;
use App\Domain\Plugins\Doors\PluginSecurityReader;
use App\Domain\Security\Gates\GateRefusal;
use App\Domain\Security\Gates\GateRefusals;
use App\Domain\Security\SecurityEventType;
use App\Domain\Security\SecurityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Teme\Contracts\Security\GateCount;
use Teme\Contracts\Security\SecurityLine;
use Teme\Contracts\Security\SecurityReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->writes = fn (string $plugin): PluginSecurityLines => new PluginSecurityLines($plugin, ['blocked' => 'Blocked', 'probe' => 'Probe'], app(SecurityLog::class));
    $this->reader = fn (string $plugin = 'sharely'): PluginSecurityReader => new PluginSecurityReader($plugin);
});

it('offers SecurityReader only when security.read is granted', function (): void {
    $doors = app(PluginDoors::class);

    expect($doors->for('tests/sharely', 'sharely', ['security.read'], [])[SecurityReader::class])->toBeInstanceOf(PluginSecurityReader::class)
        ->and($doors->for('tests/sharely', 'sharely', ['security.log'], []))->not->toHaveKey(SecurityReader::class);
});

it('reads back only the plugin’s own lines, newest first, never another plugin’s or core’s', function (): void {
    $user = User::factory()->create();
    ($this->writes)('sharely')->write('blocked', 'First', userId: $user->id, address: '203.0.113.5');
    $this->travel(5)->minutes();
    ($this->writes)('sharely')->write('probe', 'Second');
    ($this->writes)('someone-else')->write('probe', 'Not mine');
    app(SecurityLog::class)->record(SecurityEventType::SignInSucceeded, $user->id);

    $lines = ($this->reader)()->ownLines(null, new DateTimeImmutable('-1 day'));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toBeInstanceOf(SecurityLine::class)
        ->and([$lines[0]->kind, $lines[0]->text, $lines[0]->address, $lines[0]->personId])->toBe(['probe', 'Second', null, null])
        ->and([$lines[1]->kind, $lines[1]->text, $lines[1]->address, $lines[1]->personId])->toBe(['blocked', 'First', '203.0.113.5', (string) $user->id])
        ->and(json_encode($lines))->not->toContain('Not mine')->not->toContain('signin');
});

it('reads one kind, since a time, up to a limit', function (): void {
    ($this->writes)('sharely')->write('blocked', 'Old');
    $this->travel(2)->hours();
    $since = now()->subHour()->toDateTimeImmutable();
    ($this->writes)('sharely')->write('blocked', 'New 1');
    ($this->writes)('sharely')->write('blocked', 'New 2');
    ($this->writes)('sharely')->write('probe', 'Other kind');

    expect(array_map(fn (SecurityLine $line): string => $line->text, ($this->reader)()->ownLines('blocked', $since)))->toHaveCount(2)->not->toContain('Old')
        ->and(($this->reader)()->ownLines(null, $since, 1))->toHaveCount(1);
});

it('refuses a limit outside 1 to 500', function (int $limit): void {
    expect(fn () => ($this->reader)()->ownLines(null, new DateTimeImmutable('-1 day'), $limit))->toThrow(InvalidArgumentException::class);
})->with([0, 501, -1]);

it('counts what the plugin’s own rule set refused and watched, by address, never another plugin’s', function (): void {
    $refusals = app(GateRefusals::class);
    $mine = new GateRefusal('sharely', 403, '', 'public');
    $theirs = new GateRefusal('someone-else', 403, '', 'public');

    $refusals->record($mine, '203.0.113.5');
    $refusals->record($mine, '203.0.113.5');
    $refusals->watch($mine, '203.0.113.5');
    $refusals->watch($mine, '203.0.113.6');
    $refusals->record($theirs, '203.0.113.7');

    $counts = ($this->reader)()->gateCounts(new DateTimeImmutable('-1 day'));

    expect($counts)->toHaveCount(2)
        ->and($counts[0])->toEqual(new GateCount('203.0.113.5', 2, 1))
        ->and($counts[1])->toEqual(new GateCount('203.0.113.6', 0, 1));
});

it('counts nothing from before the time asked', function (): void {
    app(GateRefusals::class)->record(new GateRefusal('sharely', 403, '', 'public'), '203.0.113.5');
    $this->travel(3)->hours();

    expect(($this->reader)()->gateCounts(now()->subHour()->toDateTimeImmutable()))->toBe([])
        ->and(($this->reader)()->gateCounts(now()->subDay()->toDateTimeImmutable()))->toHaveCount(1);
});

it('returns at most 1,000 addresses', function (): void {
    $now = now();
    $rows = [];

    foreach (range(1, 1005) as $index) {
        $rows[] = [
            'type' => 'request.refused', 'subject' => 'gate:sharely', 'user_id' => null, 'ip' => '10.1.'.intdiv($index, 256).'.'.($index % 256),
            'hour' => $now->copy()->startOfHour(), 'context' => json_encode(['plugin' => 'sharely']), 'first_at' => $now, 'last_at' => $now, 'counted' => true, 'count' => 1,
        ];
    }

    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('security_events')->insert($chunk);
    }

    expect(($this->reader)()->gateCounts(new DateTimeImmutable('-1 day')))->toHaveCount(SecurityReader::MOST_COUNTS);
});
