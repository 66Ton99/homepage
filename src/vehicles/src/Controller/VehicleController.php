<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Vehicle;
use App\Enum\PropulsionType;
use App\Enum\UnitSystem;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Read\VehiclePageBuilder;
use App\Repository\MakeRepository;
use App\Repository\RevisionRepository;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class VehicleController extends AbstractController
{
    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly MakeRepository $makes,
        private readonly RevisionRepository $revisions,
        private readonly VehiclePageBuilder $page,
    ) {
    }

    #[Route('/vehicles', name: 'vehicles_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $category = self::enum(VehicleCategory::class, $request->query->get('category'));
        $propulsion = self::enum(PropulsionType::class, $request->query->get('propulsion'));
        $query = trim((string) $request->query->get('q', ''));

        return $this->render('vehicle/index.html.twig', [
            'makes' => $this->makes->findWithPublishedCounts(),
            'vehicles' => $this->vehicles->findPublished(null, $category, $propulsion, '' === $query ? null : $query),
            'total' => $this->vehicles->countPublished(null, $category, $propulsion, '' === $query ? null : $query),
            'recent' => $this->vehicles->findRecentlyEdited(),
            'needsData' => $this->vehicles->findNeedingData(),
            'category' => $category,
            'propulsion' => $propulsion,
            'query' => $query,
            'categories' => VehicleCategory::cases(),
            'propulsion_types' => PropulsionType::cases(),
            'units' => self::unitSystem($request),
        ]);
    }

    #[Route('/vehicles/{make}', name: 'vehicles_make', requirements: ['make' => '[a-z0-9-]+'], methods: ['GET'])]
    public function make(string $make, Request $request): Response
    {
        $entity = $this->makes->findOneBySlug($make) ?? throw new NotFoundHttpException();

        return $this->render('vehicle/make.html.twig', [
            'make' => $entity,
            'vehicles' => $this->vehicles->findPublished($entity),
            'units' => self::unitSystem($request),
        ]);
    }

    #[Route(
        '/vehicles/{make}/{slug}',
        name: 'vehicles_show',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['GET'],
    )]
    public function show(string $make, string $slug, Request $request): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug);

        if (null === $vehicle) {
            // A slug the vehicle used to answer to keeps answering, permanently.
            $renamed = $this->vehicles->findByFormerPath($make, $slug);
            if (null !== $renamed) {
                return $this->redirectToRoute('vehicles_show', [
                    'make' => $renamed->getMake()->getSlug(),
                    'slug' => $renamed->getSlug(),
                ], Response::HTTP_MOVED_PERMANENTLY);
            }

            throw new NotFoundHttpException();
        }

        // Removed is not missing: the record and its history stay, and a
        // moderator can put it back.
        if (VehicleStatus::Removed === $vehicle->getStatus() && !$this->isGranted('ROLE_MODERATOR')) {
            return $this->render('vehicle/removed.html.twig', ['vehicle' => $vehicle], new Response(status: Response::HTTP_GONE));
        }

        if (!$vehicle->isPublished() && !$this->isGranted('ROLE_EDITOR')) {
            throw new NotFoundHttpException();
        }

        $units = self::unitSystem($request);
        $locale = $request->getLocale();

        $response = new Response();
        $this->applyValidators($response, $vehicle, $units, $locale);

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $this->render('vehicle/show.html.twig', [
            'vehicle' => $vehicle,
            'groups' => $this->page->specifications($vehicle, $units, $locale),
            'translation' => $vehicle->getTranslation($locale),
            'fallback' => $vehicle->getTranslation('en'),
            'history' => $this->revisions->findHistory($vehicle, 5),
            'unknowns' => $this->page->unknownCount($vehicle),
            'units' => $units,
        ], $response);
    }

    /**
     * Cache validators derived from the current revision.
     *
     * An edit moves the vehicle's revision pointer, so the next request cannot
     * be answered from a stale copy; an unchanged page with a matching
     * validator answers `304` without rendering. The unit system and the
     * locale are part of the tag because they change the bytes.
     */
    private function applyValidators(Response $response, Vehicle $vehicle, UnitSystem $units, string $locale): void
    {
        $revision = $vehicle->getCurrentRevision();
        if (null === $revision) {
            return;
        }

        $response->setEtag(hash('xxh128', implode('|', [$revision->validator(), $units->value, $locale])));
        $response->setLastModified($vehicle->getUpdatedAt());
        $response->setPublic();
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T|null
     */
    private static function enum(string $enum, mixed $value): ?\BackedEnum
    {
        return \is_string($value) && '' !== $value ? $enum::tryFrom($value) : null;
    }

    /**
     * Metric unless the URL says otherwise, and the choice stays in the URL so
     * the page is linkable in that state.
     */
    private static function unitSystem(Request $request): UnitSystem
    {
        return UnitSystem::tryFrom((string) $request->query->get('units', '')) ?? UnitSystem::Metric;
    }
}
