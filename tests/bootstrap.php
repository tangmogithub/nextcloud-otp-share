<?php

declare(strict_types=1);

/**
 * Minimal autoloader for unit tests of the pure service classes.
 * Full Nextcloud integration tests require a Nextcloud server checkout.
 */

spl_autoload_register(static function (string $class): void {
	$prefixes = [
		'OCA\\OtpShare\\Tests\\' => __DIR__ . '/',
		'OCA\\OtpShare\\' => __DIR__ . '/../lib/',
	];
	foreach ($prefixes as $prefix => $baseDir) {
		if (str_starts_with($class, $prefix)) {
			$relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			$file = $baseDir . $relative;
			if (is_file($file)) {
				require_once $file;
			}
			return;
		}
	}
});
