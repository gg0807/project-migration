<?php

declare(strict_types=1);

/**
 * Runs `php -l` on every .php / .ctp file under app/, src/ and tests/ with the current PHP binary.
 * Usage: php tests/lint.php   (or: composer lint)
 */

$root  = dirname(__DIR__);
$dirs  = ['app', 'src', 'tests'];
$files = [];

foreach ($dirs as $dir) {
    $path = $root . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($path)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['php', 'ctp'], true)) {
            $files[] = $file->getPathname();
        }
    }
}

sort($files);
$failed = 0;

foreach ($files as $file) {
    $output = [];
    $code   = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $output, $code);
    $relative = substr($file, strlen($root) + 1);
    if ($code !== 0) {
        $failed++;
        echo "FAIL  {$relative}\n      " . implode("\n      ", $output) . "\n";
    } else {
        echo "OK    {$relative}\n";
    }
}

printf("\n%d file(s) checked with PHP %s, %d failure(s).\n", count($files), PHP_VERSION, $failed);
exit($failed === 0 ? 0 : 1);
