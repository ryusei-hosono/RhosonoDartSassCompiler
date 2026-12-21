<?php declare(strict_types=1);

$projectAutoload = \dirname(__DIR__, 4) . '/vendor/autoload.php';
$localAutoload = \dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($localAutoload)) {
    require_once $localAutoload;
} elseif (is_file($projectAutoload)) {
    require_once $projectAutoload;
} else {
    throw new \RuntimeException('Unable to locate Composer autoload.php for RhosonoDartSassCompiler tests.');
}

if (!class_exists(\Rhosono\DartSassCompiler\RhosonoDartSassCompiler::class)) {
    spl_autoload_register(static function (string $class): void {
        $prefixes = [
            'Rhosono\\DartSassCompiler\\Tests\\' => __DIR__ . '/',
            'Rhosono\\DartSassCompiler\\' => \dirname(__DIR__) . '/src/',
        ];

        foreach ($prefixes as $prefix => $baseDir) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
            $file = $baseDir . $relative;
            if (is_file($file)) {
                require_once $file;
            }
        }
    });
}
