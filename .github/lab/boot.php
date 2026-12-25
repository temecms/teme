<?php
// Times the application's boot as a test does it. Lab only.
require getcwd().'/vendor/autoload.php';
$x = simplexml_load_file('phpunit.xml');
foreach ($x->php->env as $e) { putenv($e['name'].'='.$e['value']); $_ENV[(string) $e['name']] = $_SERVER[(string) $e['name']] = (string) $e['value']; }
class LabApp extends Illuminate\Foundation\Application {
    public static array $t = [];
    protected function bootProvider(Illuminate\Support\ServiceProvider $p) { $s = hrtime(true); $r = parent::bootProvider($p); self::$t['boot '.get_class($p)] = (self::$t['boot '.get_class($p)] ?? 0) + hrtime(true) - $s; return $r; }
    public function register($p, $force = false) { $s = hrtime(true); $r = parent::register($p, $force); $n = is_string($p) ? $p : get_class($p); self::$t['register '.$n] = (self::$t['register '.$n] ?? 0) + hrtime(true) - $s; return $r; }
    public function bootstrapWith(array $b) { foreach ($b as $c) { $s = hrtime(true); parent::bootstrapWith([$c]); self::$t['step '.$c] = (self::$t['step '.$c] ?? 0) + hrtime(true) - $s; } }
}
$src = str_replace(['Application::configure(', "<?php"], ['\\LabApp::configure(', '<?php'], file_get_contents('bootstrap/app.php'));
file_put_contents('bootstrap/app_lab.php', $src);
$n = 40; $all = 0;
for ($i = 0; $i <= $n; $i++) {
    if ($i === 1) { LabApp::$t = []; }
    $s = hrtime(true);
    $app = require 'bootstrap/app_lab.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if ($i > 0) { $all += hrtime(true) - $s; }
    $app->flush(); Illuminate\Container\Container::setInstance(null); Illuminate\Support\Facades\Facade::clearResolvedInstances();
}
printf("BOOT average %.1f ms\n", $all / $n / 1e6);
arsort(LabApp::$t);
foreach (array_slice(LabApp::$t, 0, 45) as $k => $v) { printf("BOOT %.2f ms %s\n", $v / $n / 1e6, $k); }
