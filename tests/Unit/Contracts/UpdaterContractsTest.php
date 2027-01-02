<?php

declare(strict_types=1);

use Teme\Contracts\Updates\CancelledByAPerson;
use Teme\Contracts\Updates\Deployment;
use Teme\Contracts\Updates\DeploymentState;
use Teme\Contracts\Updates\GuardsUpdate;
use Teme\Contracts\Updates\HasPartHealth;
use Teme\Contracts\Updates\HasUpdaterOfItsOwn;
use Teme\Contracts\Updates\PartHealth;
use Teme\Contracts\Updates\PlatformRefused;
use Teme\Contracts\Updates\PlatformUnreadable;
use Teme\Contracts\Updates\Start;
use Teme\Contracts\Updates\UpdaterPlatform;
use Teme\Contracts\Updates\UpdaterPlatformRegistrar;

it('gives every updater contract its @since and nothing from a framework', function (string $class): void {
    $reflection = new ReflectionClass($class);

    expect($reflection->getDocComment())->toContain('@since 1.10.0');

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class || ! $method->isUserDefined()) {
            continue;
        }

        expect($method->getDocComment())->toContain('@since 1.10.0');
    }

    $types = array_map(fn (ReflectionProperty $property): ?ReflectionType => $property->getType(), $reflection->getProperties(ReflectionProperty::IS_PUBLIC));

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() !== $class) {
            continue;
        }

        $types[] = $method->getReturnType();

        foreach ($method->getParameters() as $parameter) {
            $types[] = $parameter->getType();
        }
    }

    foreach (array_filter($types) as $type) {
        $named = $type instanceof ReflectionNamedType ? [$type] : $type->getTypes();

        foreach ($named as $one) {
            if ($one->isBuiltin() || in_array($one->getName(), ['self', 'static', DateTimeImmutable::class, Closure::class], true)) {
                continue;
            }

            expect($one->getName())->toStartWith('Teme\\Contracts\\');
        }
    }
})->with([
    [UpdaterPlatform::class],
    [HasPartHealth::class],
    [GuardsUpdate::class],
    [HasUpdaterOfItsOwn::class],
    [UpdaterPlatformRegistrar::class],
    [Deployment::class],
    [DeploymentState::class],
    [PartHealth::class],
    [PlatformRefused::class],
    [Start::class],
    [PlatformUnreadable::class],
]);

it('marks a driver whose host cancels only at a person\'s word, with nothing to implement', function (): void {
    $reflection = new ReflectionClass(CancelledByAPerson::class);

    expect($reflection->isInterface())->toBeTrue()
        ->and($reflection->getMethods())->toBe([])
        ->and($reflection->getDocComment())->toContain('@since');
});

it('names the states a host deployment is in', function (): void {
    expect(array_column(DeploymentState::cases(), 'name'))->toBe(['Queued', 'Running', 'Waiting', 'Succeeded', 'Failed', 'Cancelled']);
});

it('names how a part’s container stands', function (): void {
    expect(array_column(PartHealth::cases(), 'name'))->toBe(['Healthy', 'Starting', 'Unhealthy', 'Missing']);
});

it('holds one deployment as the host reports it, with Teme’s own words for why it failed', function (): void {
    $startedAt = new DateTimeImmutable('2026-12-02 08:00:00');
    $deployment = new Deployment('d1', DeploymentState::Failed, 'The host stopped it.', $startedAt, null);

    expect($deployment->id)->toBe('d1')
        ->and($deployment->state)->toBe(DeploymentState::Failed)
        ->and($deployment->reason)->toBe('The host stopped it.')
        ->and($deployment->startedAt)->toBe($startedAt)
        ->and($deployment->finishedAt)->toBeNull();
});

it('lets a driver say a host refused or can’t be read just now', function (): void {
    $refused = new PlatformRefused('The host said no.');

    expect($refused)->toBeInstanceOf(RuntimeException::class)
        ->and(PlatformUnreadable::from($refused)->getMessage())->toBe('The host said no.')
        ->and(PlatformUnreadable::from($refused)->getPrevious())->toBe($refused);
});
