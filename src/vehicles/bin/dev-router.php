<?php

declare(strict_types=1);

/**
 * Router for PHP's built-in server, so a local run matches how nginx serves
 * this application.
 *
 *   php -S 127.0.0.1:8912 -t public bin/dev-router.php
 *
 * nginx hands every /vehicles/ and /uk/vehicles/ request to the front
 * controller and serves /vehicles/build/ from public/build/ through an alias.
 * The built-in server has no aliases, so the same two rules are written here.
 * Nothing in this file runs anywhere but a developer's machine.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', \PHP_URL_PATH) ?: '/';

// The asset locations nginx aliases. Anything else static under the prefix is
// not servable there either, and is not servable here.
foreach (['/vehicles/build/' => '/build/', '/vehicles/bundles/' => '/bundles/'] as $prefix => $real) {
    if (str_starts_with($path, $prefix)) {
        $file = __DIR__.'/../public'.$real.substr($path, \strlen($prefix));

        if (is_file($file)) {
            header('Content-Type: '.match (pathinfo($file, \PATHINFO_EXTENSION)) {
                'css' => 'text/css',
                'js' => 'text/javascript',
                'json' => 'application/json',
                'svg' => 'image/svg+xml',
                'png' => 'image/png',
                default => 'application/octet-stream',
            });
            readfile($file);

            return true;
        }

        http_response_code(404);

        return true;
    }
}

// Everything else is the front controller, exactly as the nginx prefix does.
$_SERVER['SCRIPT_NAME'] = '/index.php';

require __DIR__.'/../public/index.php';
