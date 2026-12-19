<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Vehicle;
use App\Enum\UnitSystem;
use App\Read\ComparisonBuilder;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Side by side, in canonical units.
 *
 * The comparison is a link, not a session: every vehicle it shows is named in
 * the URL, so a reader can send somebody "these two, in imperial" and have it
 * mean the same thing tomorrow.
 */
final class CompareController extends AbstractController
{
    /** Four columns fit the layout, and past three the table stops being read. */
    private const int MAX_VEHICLES = 4;

    /**
     * The documented shorthand from the URL map — `?a=…&b=…`. A no-JS form
     * cannot produce those names, so `v[]` is accepted too and both end up in
     * the same place.
     */
    private const array SLOTS = ['a', 'b', 'c', 'd'];

    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly ComparisonBuilder $comparison,
    ) {
    }

    // Matched ahead of /vehicles/{make}, which would otherwise swallow it the
    // moment the controllers are loaded in a different order. "compare" is
    // therefore a manufacturer slug nobody can have.
    #[Route('/vehicles/compare', name: 'vehicles_compare', priority: 10, methods: ['GET'])]
    public function compare(Request $request): Response
    {
        $requested = self::requestedPaths($request);
        $vehicles = [];
        $missing = [];

        foreach ($requested as $path) {
            [$make, $slug] = array_pad(explode('/', $path, 2), 2, '');
            $vehicle = '' === $slug ? null : $this->vehicles->findByPath($make, $slug);

            if (null === $vehicle || !$vehicle->isPublished()) {
                $missing[] = $path;
                continue;
            }

            $vehicles[] = $vehicle;
        }

        $units = self::unitSystem($request);
        $locale = $request->getLocale();

        return $this->render('vehicle/compare.html.twig', [
            'vehicles' => $vehicles,
            'missing' => $missing,
            'groups' => \count($vehicles) >= 2 ? $this->comparison->build($vehicles, $units, $locale) : [],
            'units' => $units,
            'slots' => self::SLOTS,
            'candidates' => $this->vehicles->findPublished(limit: 200),
            'query' => self::linkParameters($vehicles, $units),
        ]);
    }

    /**
     * Vehicle paths in the order the reader asked for them, de-duplicated.
     *
     * @return list<string>
     */
    private static function requestedPaths(Request $request): array
    {
        $paths = [];

        foreach (self::SLOTS as $slot) {
            $value = $request->query->get($slot);
            if (\is_string($value) && '' !== trim($value)) {
                $paths[] = trim($value, " /");
            }
        }

        /** @var list<mixed> $repeated */
        $repeated = $request->query->all()['v'] ?? [];
        foreach ($repeated as $value) {
            if (\is_string($value) && '' !== trim($value)) {
                $paths[] = trim($value, " /");
            }
        }

        return \array_slice(array_values(array_unique($paths)), 0, self::MAX_VEHICLES);
    }

    /**
     * The canonical `?a=…&b=…` form of the current comparison, for the unit
     * switch and for anybody copying the address bar.
     *
     * @param list<Vehicle> $vehicles
     *
     * @return array<string, string>
     */
    private static function linkParameters(array $vehicles, UnitSystem $units): array
    {
        $parameters = [];
        foreach ($vehicles as $index => $vehicle) {
            $parameters[self::SLOTS[$index]] = $vehicle->getPath();
        }

        if (UnitSystem::Metric !== $units) {
            $parameters['units'] = $units->value;
        }

        return $parameters;
    }

    private static function unitSystem(Request $request): UnitSystem
    {
        return UnitSystem::tryFrom((string) $request->query->get('units', '')) ?? UnitSystem::Metric;
    }
}
