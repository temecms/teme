<?php

declare(strict_types=1);

use App\Domain\Meaning\Jobs\BuildEmbeddings;
use App\Domain\Meaning\Jobs\DropRetiredSpace;
use App\Domain\Meaning\MeaningProgress;
use App\Domain\Meaning\MeaningSection;
use App\Domain\Meaning\Operations\Input\MeaningActorInput;
use App\Domain\Meaning\Operations\Input\StartMeaningInput;
use App\Domain\Meaning\Operations\Input\SwitchMeaningOffInput;
use App\Domain\Meaning\Operations\PauseMeaning;
use App\Domain\Meaning\Operations\StartMeaning;
use App\Domain\Meaning\Operations\SwitchMeaningOff;
use App\Domain\Meaning\SpaceState;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Meaning\MeaningFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create()->assignRole('administrator');
    [$this->store, $this->texts] = MeaningFixtures::fakes();
    $this->items = collect(['Tomatoes in pots', 'Pruning roses', 'Bees in spring'])
        ->map(fn (string $title) => MeaningFixtures::publish($this->admin, $title, "All about {$title}."));
    MeaningFixtures::operator();
});

it('learns every published item in one request, then makes its space the active one', function (): void {
    MeaningFixtures::holdBuilds();

    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', (string) $this->admin->id));
    $space = $this->store->buildingSpace();

    expect($space)->not->toBeNull()
        ->and(MeaningSection::on())->toBeTrue()
        ->and(MeaningSection::model())->toBe('openai:text-embedding-3-small')
        ->and(MeaningProgress::figures()['space'] ?? null)->toBe($space->id);

    MeaningFixtures::runBuilds();

    expect($this->texts->sent)->toHaveCount(1)
        ->and($this->texts->sent[0]['texts'])->toHaveCount(3)
        ->and($this->store->activeSpace()?->id)->toBe($space->id)
        ->and($this->store->countIn($space->id))->toBe(3)
        ->and($this->store->space($space->id)->itemsWanted)->toBe(3)
        ->and(MeaningProgress::figures())->toBeNull();
});

it('stops when a person pauses it, keeping what is done, and carries on when started again', function (): void {
    MeaningFixtures::holdBuilds();
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', (string) $this->admin->id));

    app(PauseMeaning::class)->execute(new MeaningActorInput((string) $this->admin->id));
    MeaningFixtures::runBuilds();

    expect($this->texts->sent)->toBe([])
        ->and(MeaningSection::paused())->toBeTrue()
        ->and($this->store->buildingSpace())->not->toBeNull();

    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', (string) $this->admin->id));
    MeaningFixtures::runBuilds();

    expect(MeaningSection::paused())->toBeFalse()
        ->and($this->texts->textsSent())->toBe(3)
        ->and($this->store->activeSpace())->not->toBeNull();
});

it('waits when the budget is reached, and carries on from where it was', function (): void {
    MeaningFixtures::holdBuilds();
    $this->texts->pauseNext = 'budget';
    app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', (string) $this->admin->id));

    MeaningFixtures::runNextBuild();

    expect($this->texts->sent)->toBe([])
        ->and(MeaningProgress::figures()['waiting'] ?? null)->toBe('budget');
    Queue::assertPushed(fn (BuildEmbeddings $job): bool => $job->after === null && $job->delay !== null);

    MeaningFixtures::runBuilds();

    expect($this->texts->textsSent())->toBe(3)
        ->and($this->store->activeSpace())->not->toBeNull();
});

it('builds a new space beside the active one when the model changes, reading the old one until the new one is complete', function (): void {
    MeaningFixtures::switchOn('openai:text-embedding-3-small');
    $old = $this->store->activeSpace();
    MeaningFixtures::holdBuilds();

    app(StartMeaning::class)->execute(new StartMeaningInput('voyage:voyage-3.5-lite', (string) $this->admin->id));
    $new = $this->store->buildingSpace();

    expect($new->name())->toBe('voyage:voyage-3.5-lite:8:r1')
        ->and($this->store->activeSpace()?->id)->toBe($old->id);

    $late = MeaningFixtures::publish($this->admin, 'Late arrival', 'Published while the new space builds.');

    expect($this->store->vectorOf($old->id, $late->id))->not->toBeNull()
        ->and($this->store->vectorOf($new->id, $late->id))->not->toBeNull();

    MeaningFixtures::runBuilds();

    expect($this->store->activeSpace()?->id)->toBe($new->id)
        ->and($this->store->space($old->id)->state)->toBe(SpaceState::Retired)
        ->and($this->store->countIn($new->id))->toBe(4);
    Queue::assertPushed(DropRetiredSpace::class, fn (DropRetiredSpace $job): bool => $job->spaceId === $old->id && $job->delay !== null);
});

it('refuses a model the site’s AI services don’t offer, and a database without the extension', function (): void {
    expect(fn () => app(StartMeaning::class)->execute(new StartMeaningInput('openai:made-up', (string) $this->admin->id)))
        ->toThrow(ValidationException::class);

    $this->store->isAvailable = false;

    expect(fn () => app(StartMeaning::class)->execute(new StartMeaningInput('openai:text-embedding-3-small', (string) $this->admin->id)))
        ->toThrow(ValidationException::class)
        ->and(MeaningSection::on())->toBeFalse();
});

it('keeps what was learned when switched off, so switching back on sends only what changed', function (): void {
    MeaningFixtures::switchOn();
    $space = $this->store->activeSpace();

    app(SwitchMeaningOff::class)->execute(new SwitchMeaningOffInput(keep: true, actorId: (string) $this->admin->id));

    expect(MeaningSection::on())->toBeFalse()
        ->and($this->store->countIn($space->id))->toBe(3);

    MeaningFixtures::publish($this->admin, 'While off', 'Not sent now.');
    expect($this->texts->textsSent())->toBe(3);

    MeaningFixtures::switchOn();

    expect($this->texts->textsSent())->toBe(4)
        ->and($this->store->activeSpace()?->id)->toBe($space->id);
});

it('removes every vector when switched off with remove', function (): void {
    MeaningFixtures::switchOn();

    app(SwitchMeaningOff::class)->execute(new SwitchMeaningOffInput(keep: false, actorId: (string) $this->admin->id));

    expect($this->store->spaces)->toBe([])
        ->and(MeaningSection::on())->toBeFalse();
});

it('writes nothing when someone who may not manage AI starts, pauses or switches it off', function (): void {
    MeaningFixtures::switchOn();
    $editor = (string) User::factory()->create()->assignRole('editor')->id;
    $before = $this->store->spaces;

    expect(fn () => app(StartMeaning::class)->execute(new StartMeaningInput('voyage:voyage-3.5-lite', $editor)))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PauseMeaning::class)->execute(new MeaningActorInput($editor)))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SwitchMeaningOff::class)->execute(new SwitchMeaningOffInput(false, $editor)))->toThrow(AuthorizationException::class);

    expect($this->store->spaces)->toEqual($before)
        ->and(MeaningSection::on())->toBeTrue()
        ->and(MeaningSection::paused())->toBeFalse();
});
