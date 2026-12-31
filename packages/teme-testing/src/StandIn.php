<?php

/**
 * A stand-in for a contract Teme implements and a plugin calls, so a
 * plugin's test never writes one by hand.
 *
 * @package Teme
 * @since   5.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Plugins\Seams\PluginServices;
use Closure;
use InvalidArgumentException;
use Mockery;

/**
 * Those contracts may gain methods in a minor of the developer kit, and a
 * class that implements one by hand then stops loading. A stand-in doesn't:
 * it answers what the test says, and a call to anything else fails, naming
 * the method.
 *
 * @since 5.0.0
 */
final class StandIn
{
    /**
     * A stand-in for the contract, which answers these methods.
     *
     *     $site = StandIn::for(SiteInfo::class, [
     *         'name' => 'Northwind',
     *         'url' => fn (string $path): string => 'https://northwind.example'.$path,
     *     ]);
     *
     * @template T of object
     *
     * @param  class-string<T>  $contract  one of those Teme gives a plugin's constructor
     * @param  array<string, mixed>  $answers  by method: the value it answers, or a closure given its arguments
     *
     * @return T
     *
     * @throws InvalidArgumentException for a contract Teme doesn't give a plugin, or a method it doesn't have
     *
     * @since 5.0.0
     */
    public static function for(string $contract, array $answers = []): object
    {
        if (! in_array($contract, PluginServices::OFFERED, true)) {
            throw new InvalidArgumentException("{$contract} isn't a contract Teme gives a plugin. Implement it yourself: those a plugin implements never gain a method within a major.");
        }

        $standIn = Mockery::mock($contract);

        foreach ($answers as $method => $answer) {
            if (! method_exists($contract, $method)) {
                throw new InvalidArgumentException("{$contract} has no method {$method}().");
            }

            $standIn->allows($method)->andReturnUsing($answer instanceof Closure ? $answer : fn (): mixed => $answer);
        }

        return $standIn;
    }
}
