<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$directories = ['config', 'src', 'public', 'tests'];
$checked = 0;
$failures = 0;

foreach ($directories as $dir) {
    $fullDir = $root . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($fullDir)) {
        fwrite(STDERR, "Missing expected directory: {$dir}\n");
        $failures++;
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($fullDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $checked++;
        $cmd = escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname());
        $output = [];
        $exitCode = 0;
        exec($cmd . ' 2>&1', $output, $exitCode);

        if ($exitCode !== 0) {
            fwrite(STDERR, implode("\n", $output) . "\n");
            $failures++;
        }
    }
}

echo "PHP syntax lint checked {$checked} file(s) with {$failures} failure(s).\n";
exit($failures > 0 ? 1 : 0);
