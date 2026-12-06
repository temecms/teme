<?php

/**
 * The leak harness behind assertWorkerSafe() (issue 946): many requests
 * through the one application the test booted, as a worker serves them one
 * after another, with what a worker forgets between them forgotten. It fails
 * the test with the check that broke, the address, and what it saw.
 *
 * @package Teme
 * @since   1.18.0
 * @license MIT
 */

declare(strict_types=1);

namespace Teme\Testing;

use App\Domain\Cache\SignedInMarker;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginRegistry;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Log\LogManager;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use ReflectionObject;
use ReflectionProperty;
use stdClass;
use UnitEnum;

final class WorkerRun
{
    /** How deep a fingerprint looks into arrays and the plugin's own objects. */
    private const int DEPTH = 8;

    /** Configuration core itself sets for each request: the admin and each public page set the locale to their own language. */
    private const array SET_PER_REQUEST = ['app.locale'];

    /** A string longer than this is fingerprinted by its length and hash. */
    private const int LONG_STRING = 120;

    /** @var array<string, true> the plugins' own classes found so far */
    private array $pluginClasses = [];

    /** How many declared classes were looked through for the plugins' own. */
    private int $classesSeen = 0;

    /** @var array<string, array{0: bool, 1: int, 2: int}> whether each address showed each viewer each of the others' data, and on which request it was first seen */
    private array $shown = [];

    /** @var list<string>|null the running plugins' folders, real paths ending in a slash */
    private ?array $folders = null;

    /**
     * @param  Person  $first  person A, whose profile carries the marker
     * @param  Person  $second  person B
     * @param  string  $marker  what A's own data carries, which nobody else may see
     */
    public function __construct(
        private readonly Person $first,
        private readonly Person $second,
        private readonly string $marker,
    ) {}

    /**
     * Runs $warmUp requests, then $requests more, A, B and an anonymous
     * reader taking turns on each address; fails the test at the first
     * answer that shows one person another's data, and at the end when a
     * running plugin's object, a static of a plugin's class, Laravel's
     * shared state or the memory in use isn't what it was after the warm-up.
     *
     * @param  list<string>  $paths
     */
    public function run(array $paths, int $requests, int $warmUp, int $memory): void
    {
        if ($paths === []) {
            Assert::fail('assertWorkerSafe() needs at least one address to ask for.');
        }

        $a = $this->first;
        $b = $this->second;
        // Each pass over the addresses takes the next order, so whoever asked
        // just before a viewer changes from pass to pass.
        $orders = [[$a, $b, null], [$a, null, $b], [$b, $a, null], [$b, null, $a], [null, $a, $b], [null, $b, $a]];
        $total = $warmUp + $requests;

        $this->forgetBetweenRequests();

        $objects = $statics = $shared = [];
        $objectsChangedAt = $staticsChangedAt = $sharedChangedAt = null;
        $memoryAtStart = 0;
        /** @var array<string, int> $growthByPath */
        $growthByPath = [];

        for ($number = 0; $number < $total; $number++) {
            $round = intdiv($number, 3);
            $path = $paths[$round % count($paths)];
            $viewer = $orders[intdiv($round, count($paths)) % count($orders)][$number % 3];

            $this->serve($path, $viewer, $number + 1);

            if ($number + 1 === $warmUp || ($warmUp === 0 && $number === 0)) {
                $objects = $this->objects();
                $statics = $this->statics();
                $shared = $this->shared();
                $memoryAtStart = $this->memory();
            } elseif ($number + 1 > $warmUp) {
                $objectsChangedAt ??= $this->changed($objects, $this->objects()) === [] ? null : $path;
                $staticsChangedAt ??= $this->changed($statics, $this->statics()) === [] ? null : $path;
                $sharedChangedAt ??= $this->changed($shared, $this->shared()) === [] ? null : $path;
                $before = $memoryAtStart + array_sum($growthByPath);
                $growthByPath[$path] = ($growthByPath[$path] ?? 0) + $this->memory() - $before;
            }
        }

        $grown = array_sum($growthByPath);
        $broken = [];

        foreach ($this->changed($objects, $this->objects()) as $property => [$was, $is]) {
            $broken[] = "the plugin check: {$property} was {$was} after the warm-up and {$is} at the end. It first changed on a request for {$objectsChangedAt}.";
        }

        foreach ($this->changed($statics, $this->statics()) as $property => [$was, $is]) {
            $broken[] = "the statics check: {$property} was {$was} after the warm-up and {$is} at the end. It first changed on a request for {$staticsChangedAt}.";
        }

        foreach ($this->changed($shared, $this->shared()) as $what => [$was, $is]) {
            $broken[] = "the shared-state check: {$what} was {$was} after the warm-up and {$is} at the end. It first changed on a request for {$sharedChangedAt}.";
        }

        if ($grown >= $memory) {
            arsort($growthByPath);
            $most = (string) array_key_first($growthByPath);
            $broken[] = 'the memory check: memory in use grew by '.self::bytes($grown).' over '.$requests.' requests, and '.self::bytes($memory).' is allowed. Requests for '.$most.' added the most, '.self::bytes($growthByPath[$most]).'.';
        }

        if ($broken !== []) {
            Assert::fail("assertWorkerSafe() found what a request left behind for the next:\n- ".implode("\n- ", $broken));
        }
    }

    /**
     * One request for this path as this person, or an anonymous reader,
     * handled and ended by the HTTP kernel as a server's would be; fails the
     * test when its answer shows another person's data or is a server error.
     */
    private function serve(string $path, ?Person $viewer, int $number): void
    {
        $request = Request::create($path, 'GET');

        if ($viewer !== null) {
            // Signed in as a browser is: the marker cookie, and the person the session would give the guard.
            $request->cookies->set(SignedInMarker::COOKIE, '1');
            Auth::guard()->setUser(User::query()->findOrFail($viewer->id));
        }

        $kernel = app(HttpKernel::class);
        $response = $kernel->handle($request);
        $answer = $response->headers.(string) $response->getContent();
        $kernel->terminate($request, $response);
        $this->forgetBetweenRequests();

        if ($response->getStatusCode() >= 500) {
            Assert::fail("assertWorkerSafe() was answered {$response->getStatusCode()} on request {$number}, for {$path} as ".self::who($viewer).', so nothing there was checked.');
        }

        foreach ($this->othersData($viewer) as $what => $value) {
            $shown = str_contains($answer, $value);
            $key = $path."\n".self::who($viewer)."\n".$what;
            $status = $response->getStatusCode();
            $before = $this->shown[$key] ??= [$shown, $number, $status];

            // Nothing of A's or B's is ever a reader's; a signed-in person may
            // be shown the other on a list, but always or never, whoever asked before.
            if (($viewer === null && $shown) || $before[0] !== $shown) {
                $seen = $viewer === null ? '' : ($shown ? ", but not on request {$before[1]}" : ", but did on request {$before[1]}")." (answered {$before[2]} then {$status})";

                Assert::fail("assertWorkerSafe(): the people check broke on {$path}. On request {$number}, the answer for ".self::who($viewer).($shown ? ' showed ' : ' didn\'t show ')."{$what}, \"{$value}\"{$seen}.");
            }
        }
    }

    /**
     * What a worker forgets between one request and the next: what Laravel's
     * queue worker forgets between jobs (the log's shared context, each
     * connection's query timing, the scoped instances and the facades'
     * resolved instances), and whoever the guards hold and what the session
     * holds, as a web worker forgets them between requests.
     */
    private function forgetBetweenRequests(): void
    {
        $log = app(LogManager::class);
        $log->flushSharedContext();
        $log->withoutContext();

        foreach (DB::getConnections() as $connection) {
            $connection->resetTotalQueryDuration();
            $connection->allowQueryDurationHandlersToRunAgain();
        }

        // The guard stays, as a worker's does: a new one would add a callback to the container on every request.
        Auth::guard()->forgetUser();

        // The session store is one for the process: empty it, as a web worker
        // does, so no request starts in the last one's session, and drop what
        // that session wrote, which the test's in-memory handler would keep.
        if (app()->resolved('session')) {
            app(SessionManager::class)->driver()->invalidate();
        }

        app()->forgetScopedInstances();
        Facade::clearResolvedInstances();
    }

    /**
     * What this viewer may never see: the other person's name and email, and
     * A's marker, for B and an anonymous reader.
     *
     * @return array<string, string>
     */
    private function othersData(?Person $viewer): array
    {
        $a = ["person A's name" => $this->first->name, "person A's email" => $this->first->email, "the marker in person A's data" => $this->marker];
        $b = ["person B's name" => $this->second->name, "person B's email" => $this->second->email];

        return match ($viewer) {
            $this->first => $b,
            $this->second => $a,
            default => [...$a, ...$b],
        };
    }

    /**
     * Laravel's state every request shares: each configuration value, the
     * names the container binds, and how many listeners each event has.
     *
     * @return array<string, string>
     */
    private function shared(): array
    {
        $found = [];

        foreach (Arr::except(Arr::dot(config()->all()), self::SET_PER_REQUEST) as $key => $value) {
            $seen = [];
            $found["the configuration's {$key}"] = $this->fingerprint($value, 0, $seen);
        }

        foreach (array_keys(app()->getBindings()) as $abstract) {
            $found["the container's binding for {$abstract}"] = 'bound';
        }

        foreach (app(Dispatcher::class)->getRawListeners() as $event => $listeners) {
            $found["the listeners to {$event}"] = count($listeners).' of them';
        }

        return $found;
    }

    /**
     * Each running plugin's properties, fingerprinted through reflection.
     *
     * @return array<string, string>
     */
    private function objects(): array
    {
        $found = [];

        foreach (app(LoadedPlugins::class)->running() as $name => $plugin) {
            $seen = [];

            foreach (self::properties($plugin) as $property) {
                $found["{$name}'s property \${$property->getName()}"] = $property->isInitialized($plugin)
                    ? $this->fingerprint($property->getValue($plugin), 0, $seen)
                    : 'unset';
            }
        }

        return $found;
    }

    /**
     * The static properties of every class loaded from a running plugin's
     * folder, fingerprinted; a class loaded since the last look counts from
     * its declared default.
     *
     * @return array<string, string>
     */
    private function statics(): array
    {
        $this->findPluginClasses();
        $found = [];

        foreach (array_keys($this->pluginClasses) as $class) {
            $reflection = new ReflectionClass($class);
            $defaults = $reflection->getDefaultProperties();

            foreach ($reflection->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                if ($property->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                $seen = [];
                $found["{$class}::\${$property->getName()}"] = $property->isInitialized()
                    ? $this->fingerprint($property->getValue(), 0, $seen)
                    : $this->fingerprint($defaults[$property->getName()] ?? null, 0, $seen);
            }
        }

        return $found;
    }

    /**
     * Notes the classes declared since the last look whose file is in a
     * running plugin's folder.
     */
    private function findPluginClasses(): void
    {
        $declared = get_declared_classes();
        $folders = $this->folders ??= $this->pluginFolders();

        foreach (array_slice($declared, $this->classesSeen) as $class) {
            $file = (new ReflectionClass($class))->getFileName();

            foreach ($file === false ? [] : $folders as $folder) {
                if (str_starts_with((string) realpath($file), $folder)) {
                    $this->pluginClasses[$class] = true;
                }
            }
        }

        $this->classesSeen = count($declared);
    }

    /**
     * @return list<string>
     */
    private function pluginFolders(): array
    {
        $folders = [];

        foreach (array_keys(app(LoadedPlugins::class)->running()) as $name) {
            $path = app(PluginRegistry::class)->find($name)?->path;
            $real = $path === null ? false : realpath($path);

            if ($real !== false) {
                // The separator realpath() gives, so a class's file is found under it on Windows too.
                $folders[] = rtrim($real, '/\\').DIRECTORY_SEPARATOR;
            }
        }

        return $folders;
    }

    /**
     * What differs between two looks: each name with what it was and is, shortened.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function changed(array $before, array $after): array
    {
        $changed = [];

        foreach ($after as $name => $value) {
            $was = $before[$name] ?? 'not there';

            if ($was !== $value) {
                $changed[$name] = [self::shortened($was), self::shortened($value)];
            }
        }

        foreach (array_diff_key($before, $after) as $name => $value) {
            $changed[$name] = [self::shortened($value), 'gone'];
        }

        return $changed;
    }

    /**
     * A value written out so two looks can be compared: scalars and arrays in
     * full, a long string by its length and hash, the plugin's own objects
     * and plain data objects by their properties, and anything else by its
     * class and identity.
     *
     * @param  array<int, true>  $seen
     */
    private function fingerprint(mixed $value, int $depth, array &$seen): string
    {
        if (is_string($value)) {
            return strlen($value) > self::LONG_STRING ? 'string('.strlen($value).') '.md5($value) : var_export($value, true);
        }

        if ($value === null || is_scalar($value)) {
            return var_export($value, true);
        }

        if ($depth >= self::DEPTH) {
            return '…';
        }

        if (is_array($value)) {
            $parts = [];

            foreach ($value as $key => $item) {
                $parts[] = var_export($key, true).' => '.$this->fingerprint($item, $depth + 1, $seen);
            }

            return 'array('.count($value).') ['.implode(', ', $parts).']';
        }

        if (! is_object($value)) {
            return get_debug_type($value);
        }

        $identity = $value::class.'#'.spl_object_id($value);

        if ($value instanceof UnitEnum || $value instanceof Closure) {
            return $value instanceof UnitEnum ? $value::class.'::'.$value->name : $identity;
        }

        if ($value instanceof Model) {
            return $identity.'('.var_export($value->getKey(), true).')';
        }

        if ($value instanceof Collection) {
            return $value::class.' '.$this->fingerprint($value->all(), $depth + 1, $seen);
        }

        if (isset($seen[spl_object_id($value)])) {
            return $identity;
        }

        if (! $value instanceof stdClass && ! $this->isPlugins($value)) {
            return $identity;
        }

        $seen[spl_object_id($value)] = true;
        $parts = [];

        foreach ($value instanceof stdClass ? get_object_vars($value) : [] as $name => $item) {
            $parts[] = $name.': '.$this->fingerprint($item, $depth + 1, $seen);
        }

        foreach ($value instanceof stdClass ? [] : self::properties($value) as $property) {
            $parts[] = $property->getName().': '.($property->isInitialized($value) ? $this->fingerprint($property->getValue($value), $depth + 1, $seen) : 'unset');
        }

        return $value::class.' {'.implode(', ', $parts).'}';
    }

    /**
     * Whether this object's class was loaded from a running plugin's folder.
     */
    private function isPlugins(object $value): bool
    {
        $this->findPluginClasses();

        return isset($this->pluginClasses[$value::class]);
    }

    /**
     * An object's own properties and those its parents declare, statics left out.
     *
     * @return list<ReflectionProperty>
     */
    private static function properties(object $object): array
    {
        $found = [];

        for ($level = new ReflectionObject($object); $level !== false; $level = $level->getParentClass()) {
            foreach ($level->getProperties() as $property) {
                if (! $property->isStatic() && $property->getDeclaringClass()->getName() === $level->getName()) {
                    $found[] = $property;
                }
            }
        }

        return $found;
    }

    /**
     * The memory in use once every cycle PHP can free is freed: the lower
     * of two readings, each after a collection, so one late free doesn't count.
     */
    private function memory(): int
    {
        gc_collect_cycles();
        $first = memory_get_usage();
        gc_collect_cycles();

        return min($first, memory_get_usage());
    }

    private static function who(?Person $viewer): string
    {
        return $viewer === null ? 'an anonymous reader' : "{$viewer->name} ({$viewer->email})";
    }

    private static function shortened(string $value): string
    {
        return mb_strlen($value) > 160 ? mb_substr($value, 0, 157).'…' : $value;
    }

    private static function bytes(int $bytes): string
    {
        return $bytes >= 1_048_576 ? round($bytes / 1_048_576, 1).' MB' : round($bytes / 1024, 1).' KB';
    }
}
