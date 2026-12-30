<?php

declare(strict_types=1);

// Validate a Composer-built archive and a fresh consuming project, never the source vendor tree.
$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/telegram-protocol-dist-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$run = static function (array $arguments, string $cwd): void {
    $process = proc_open($arguments, [STDIN, STDOUT, STDERR], $pipes, $cwd);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Distribution command failed');
    }
};
$composer = getenv('COMPOSER_BINARY') ?: 'composer';
try {
    $run([$composer, 'archive', '--format=tar', '--dir=' . $temporary, '--file=protocol', '--no-interaction'], $root);
    $archive = new PharData($temporary . '/protocol.tar');
    foreach (
        ['composer.json', 'composer.lock', 'LICENSE', 'README.md', 'src/Envelope.php',
        'src/ControlMessage.php', 'src/DeliveryMessage.php', 'src/SessionMessage.php', 'src/FileMessage.php',
        'docs/PROTOCOL-V1.md', 'docs/CONTROL-V1.md', 'docs/DELIVERY-V1.md', 'docs/SESSION-V1.md',
        'docs/FILES-V1.md', 'docs/INTEGRATION.md', 'docs/RELEASE.md'] as $required
    ) {
        if (!isset($archive[$required])) {
            throw new RuntimeException('Missing distribution file: ' . $required);
        }
    }
    foreach (['vendor', '.git', '.github', 'tests', 'tools', '.phpunit.cache', 'AGENTS.md'] as $excluded) {
        if (isset($archive[$excluded])) {
            throw new RuntimeException('Development files in distribution: ' . $excluded);
        }
    }
    $package = $temporary . '/package';
    $archive->extractTo($package);
    $consumer = $temporary . '/consumer';
    mkdir($consumer);
    file_put_contents($consumer . '/composer.json', json_encode([
        'name' => 'trademinator/protocol-distribution-check',
        'require' => ['trademinator/telegram-protocol' => '1.0.0'],
        'repositories' => [
            ['type' => 'path', 'url' => $package, 'options' => [
                'symlink' => false, 'versions' => ['trademinator/telegram-protocol' => '1.0.0'],
            ]],
            ['packagist.org' => false],
        ],
        'config' => ['allow-plugins' => false],
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n");
    $run([$composer, 'validate', '--strict'], $package);
    $run([
        $composer, 'update', '--no-dev', '--no-scripts', '--no-plugins', '--no-interaction', '--optimize-autoloader',
    ], $consumer);
    $run([$composer, 'check-platform-reqs', '--no-dev'], $consumer);
    $installed = json_decode(
        file_get_contents($consumer . '/vendor/composer/installed.json'),
        true,
        32,
        JSON_THROW_ON_ERROR,
    );
    if (array_column($installed['packages'], 'name') !== ['trademinator/telegram-protocol']) {
        throw new RuntimeException('Unexpected runtime dependency');
    }
    $autoload = $consumer . '/vendor/autoload.php';
    foreach (['runtime-smoke.php', 'check-boundaries.php'] as $script) {
        $run([
            PHP_BINARY, '-d', 'memory_limit=64M', $root . '/tools/' . $script, $autoload, $root . '/tests/Fixtures',
        ], $consumer);
    }
    echo "Composer archive and isolated consumer checks passed.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($temporary);
}
