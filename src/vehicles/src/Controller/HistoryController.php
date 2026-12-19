<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Revision;
use App\Repository\RevisionRepository;
use App\Repository\VehicleRepository;
use App\Wiki\SnapshotDiff;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The revision list and the diff between any two revisions.
 *
 * Both are excluded from indexing: a crawler that follows every diff URL walks
 * a combinatorial explosion of pages that say nothing a search result should
 * lead to.
 */
final class HistoryController extends AbstractController
{
    public function __construct(
        private readonly VehicleRepository $vehicles,
        private readonly RevisionRepository $revisions,
    ) {
    }

    #[Route(
        '/vehicles/{make}/{slug}/history',
        name: 'vehicles_history',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['GET'],
    )]
    public function history(string $make, string $slug): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug) ?? throw new NotFoundHttpException();

        return $this->render('vehicle/history.html.twig', [
            'vehicle' => $vehicle,
            'revisions' => $this->revisions->findHistory($vehicle),
            'total' => $this->revisions->countFor($vehicle),
        ]);
    }

    #[Route(
        '/vehicles/{make}/{slug}/history/{from}..{to}',
        name: 'vehicles_diff',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+', 'from' => '\d+', 'to' => '\d+'],
        methods: ['GET'],
    )]
    public function diff(string $make, string $slug, int $from, int $to): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug) ?? throw new NotFoundHttpException();

        $before = $this->revision($from, $vehicle->getId());
        $after = $this->revision($to, $vehicle->getId());

        return $this->render('vehicle/diff.html.twig', [
            'vehicle' => $vehicle,
            'from' => $before,
            'to' => $after,
            'diff' => SnapshotDiff::between($before->getSnapshot(), $after->getSnapshot()),
        ]);
    }

    private function revision(int $id, ?int $vehicleId): Revision
    {
        $revision = $this->revisions->find($id);

        // A revision id from another vehicle would render a diff between two
        // unrelated pages, which is a nonsense rather than a permission
        // problem — but it is still not a page this URL names.
        if (null === $revision || $revision->getVehicle()->getId() !== $vehicleId) {
            throw new NotFoundHttpException();
        }

        return $revision;
    }
}
