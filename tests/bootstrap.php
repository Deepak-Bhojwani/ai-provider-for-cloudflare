<?php

/**
 * PHPUnit bootstrap.
 *
 * Loads the Composer autoloader, which provides both the plugin classes
 * (PSR-4 `WordPress\CloudflareAiProvider\`) and the PHP AI Client SDK (dev dependency).
 *
 * @package WordPress\CloudflareAiProvider
 */

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!file_exists($autoload)) {
    fwrite(STDERR, "Composer dependencies are not installed. Run `composer install` first.\n");
    exit(1);
}

require $autoload;

// Ensure the plugin classes are autoloadable even if the Composer autoloader was
// generated for a different package. This is a no-op once `composer dump-autoload`
// has mapped the `WordPress\CloudflareAiProvider\` PSR-4 prefix to `src/`.
spl_autoload_register(static function (string $class): void {
    $prefix = 'WordPress\\CloudflareAiProvider\\';
    $len = strlen($prefix);
    if (strncmp($class, $prefix, $len) !== 0) {
        return;
    }
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, $len)) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});
