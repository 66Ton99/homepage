<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\PropulsionType;
use App\Enum\UnitSystem;
use App\Enum\VehicleCategory;
use App\Repository\MakeRepository;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Find a vehicle by make, model, year or free text.
 *
 * A plain GET form over the same query the index filters with, so the result
 * is a URL: everything the reader chose is in it, nothing is remembered in a
 * session, and the page they are looking at is the page they can send.
 */
final class SearchController extends AbstractController
{
    private const int PER_PAGE = 40;

    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly MakeRepository $makes,
    ) {
    }

    // Ahead of /vehicles/{make} — see CompareController. "search" is likewise
    // a slug no manufacturer can take.
    #[Route('/vehicles/search', name: 'vehicles_search', priority: 10, methods: ['GET'])]
    public function search(Request $request): Response
    {
        $query = trim((string) $request->query->get('q', ''));
        $make = $this->makes->findOneBySlug((string) $request->query->get('make', ''));
        $category = VehicleCategory::tryFrom((string) $request->query->get('category', ''));
        $propulsion = PropulsionType::tryFrom((string) $request->query->get('propulsion', ''));
        $year = self::year($request);
        $page = max(1, $request->query->getInt('page', 1));

        $searched = '' !== $query
            || null !== $make
            || null !== $category
            || null !== $propulsion
            || null !== $year;

        $total = $searched
            ? $this->vehicles->countPublished($make, $category, $propulsion, '' === $query ? null : $query, $year)
            : 0;

        return $this->render('vehicle/search.html.twig', [
            'searched' => $searched,
            'query' => $query,
            'make' => $make,
            'category' => $category,
            'propulsion' => $propulsion,
            'year' => $year,
            'results' => $searched
                ? $this->vehicles->findPublished(
                    $make,
                    $category,
                    $propulsion,
                    '' === $query ? null : $query,
                    $year,
                    self::PER_PAGE,
                    ($page - 1) * self::PER_PAGE,
                )
                : [],
            'total' => $total,
            'page' => $page,
            'pages' => (int) ceil($total / self::PER_PAGE),
            'makes' => $this->makes->findWithPublishedCounts(),
            'years' => $this->vehicles->publishedModelYears(),
            'categories' => VehicleCategory::cases(),
            'propulsion_types' => PropulsionType::cases(),
            'units' => UnitSystem::tryFrom((string) $request->query->get('units', '')) ?? UnitSystem::Metric,
        ]);
    }

    /**
     * A model year, when the reader gave one that could be a model year.
     *
     * Nonsense is dropped rather than matched against nothing: a stray `?year=
     * enduro` should return the unfiltered list, not an empty page that looks
     * like the wiki has no bikes.
     */
    private static function year(Request $request): ?int
    {
        $raw = trim((string) $request->query->get('year', ''));

        if (!ctype_digit($raw)) {
            return null;
        }

        $year = (int) $raw;

        return $year >= 1885 && $year <= 2100 ? $year : null;
    }
}
