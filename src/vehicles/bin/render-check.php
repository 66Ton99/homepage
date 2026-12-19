<?php

declare(strict_types=1);

/**
 * Asks the application to render both seed vehicles, in both languages, and
 * checks that what comes back is the page and not an empty frame.
 *
 * Used by the restore drill and usable on its own against any database — an
 * application that boots is not the same thing as an application that works,
 * and the difference is exactly what a restore has to prove.
 */

use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

$root = \dirname(__DIR__);
require $root.'/vendor/autoload.php';
chdir($root);

(new Dotenv())->bootEnv($root.'/.env');
$_SERVER['APP_ENV'] ??= 'prod';
$_SERVER['APP_DEBUG'] = '0';

$kernel = new App\Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();

/** Each page, and the things that must be on it. */
$expected = [
    '/vehicles/ktm/freeride-e-2027' => ['Freeride E', '24.4', 'at the motor shaft', '13:50', '90–265'],
    '/uk/vehicles/ktm/freeride-e-2027' => ['Freeride E', 'Крутний момент', 'Колісна база'],
    '/vehicles/stark/varg-ex-2025' => ['VARG EX', '7.2', '60 hp', '80 hp'],
    '/uk/vehicles/stark/varg-ex-2025' => ['VARG EX', '1 035,8'],
    '/vehicles/compare?a=ktm/freeride-e-2027&b=stark/varg-ex-2025' => ['at the rear wheel', 'converted'],
    '/vehicles/api/v1/vehicles' => ['freeride-e-2027', 'varg-ex-2025'],
];

$failed = false;

foreach ($expected as $url => $needles) {
    $response = $kernel->handle(Request::create($url));

    // Ukrainian groups thousands with a non-breaking space, so compare on
    // normalised whitespace rather than on the byte the formatter chose.
    $body = (string) preg_replace('/(*UCP)\s+/u', ' ', (string) $response->getContent());

    $missing = array_values(array_filter($needles, static fn (string $n): bool => !str_contains($body, $n)));
    $ok = 200 === $response->getStatusCode() && [] === $missing;
    $failed = $failed || !$ok;

    printf(
        "    %-62s %d  %s\n",
        $url,
        $response->getStatusCode(),
        $ok ? 'ok' : 'MISSING: '.implode(', ', $missing),
    );
}

exit($failed ? 1 : 0);
