<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AppUser;
use App\Entity\Report;
use App\Entity\Revision;
use App\Repository\AppUserRepository;
use App\Repository\ReportRepository;
use App\Repository\RevisionRepository;
use App\Repository\VehicleRepository;
use App\Wiki\RevisionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * What a moderator does after the fact.
 *
 * Every edit is live the moment it is saved — a pre-moderation queue was
 * rejected as a single-maintainer bottleneck that guarantees a stale wiki.
 * What is here instead is the other half of that bargain: revert, block, and
 * revert everything one account ever wrote, in one action.
 */
final class ModerationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RevisionRepository $revisions,
        private readonly ReportRepository $reports,
        private readonly RevisionService $revisionService,
    ) {
    }

    #[Route('/vehicles/moderation', name: 'vehicles_moderation', priority: 10, methods: ['GET'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function queue(): Response
    {
        return $this->render('moderation/queue.html.twig', [
            'reports' => $this->reports->findOpen(),
            'recent' => $this->revisions->findRecent(),
        ]);
    }

    /**
     * Put an earlier revision back.
     *
     * The restore is itself a revision: the bad edit stays in history with its
     * author still attributed, because history that quietly loses what happened
     * is not an audit trail.
     */
    #[Route(
        '/vehicles/{make}/{slug}/history/{revision}/rollback',
        name: 'vehicles_rollback',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+', 'revision' => '\d+'],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_MODERATOR')]
    public function rollback(string $make, string $slug, int $revision, Request $request, VehicleRepository $vehicles): Response
    {
        $vehicle = $vehicles->findByPath($make, $slug) ?? throw new NotFoundHttpException();
        $target = $this->revisions->find($revision);

        if (null === $target || $target->getVehicle()->getId() !== $vehicle->getId()) {
            throw new NotFoundHttpException();
        }

        if (!$this->isCsrfTokenValid('rollback'.$revision, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $this->revisionService->rollback($vehicle, $target, $this->moderator());
        $this->addFlash('notice', 'moderation.rolled_back');

        return $this->redirectToRoute('vehicles_history', ['make' => $make, 'slug' => $slug]);
    }

    /**
     * Undo everything one account wrote, and stop it writing more.
     *
     * One action, because a spammer's damage is spread over every page they
     * touched and a moderator undoing it page by page is how a wiki loses its
     * maintainer.
     */
    #[Route('/vehicles/moderation/revert/{id}', name: 'vehicles_mass_revert', requirements: ['id' => '\d+'], priority: 10, methods: ['POST'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function massRevert(int $id, Request $request, AppUserRepository $users): Response
    {
        $author = $users->find($id) ?? throw new NotFoundHttpException();

        if (!$this->isCsrfTokenValid('revert'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $reason = trim((string) $request->request->get('reason')) ?: 'abuse';

        // Blocked first: reverting while the account can still write is a race
        // the moderator loses.
        $author->block($reason);
        $this->em->flush();

        $written = $this->revisionService->massRevert($author, $this->moderator(), $reason);

        $this->addFlash('notice', 'moderation.reverted');

        return $this->render('moderation/reverted.html.twig', [
            'author' => $author,
            'revisions' => $written,
        ]);
    }

    #[Route('/vehicles/moderation/block/{id}', name: 'vehicles_block', requirements: ['id' => '\d+'], priority: 10, methods: ['POST'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function block(int $id, Request $request, AppUserRepository $users): Response
    {
        $account = $users->find($id) ?? throw new NotFoundHttpException();

        if (!$this->isCsrfTokenValid('block'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        if ($account->isBlocked()) {
            $account->unblock();
        } else {
            $account->block(trim((string) $request->request->get('reason')) ?: 'abuse');
        }

        $this->em->flush();

        return $this->redirectToRoute('vehicles_moderation');
    }

    /** Anybody may flag a revision; only a moderator sees the queue. */
    #[Route(
        '/vehicles/{make}/{slug}/history/{revision}/report',
        name: 'vehicles_report',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+', 'revision' => '\d+'],
        methods: ['POST'],
    )]
    public function report(
        string $make,
        string $slug,
        int $revision,
        Request $request,
        RateLimiterFactoryInterface $reportLimiter,
    ): Response {
        $target = $this->revisions->find($revision) ?? throw new NotFoundHttpException();

        if (!$this->isCsrfTokenValid('report'.$revision, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $limit = $reportLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }

        $reporter = $this->getUser();

        $report = (new Report())
            ->setRevision($target)
            ->setReporter($reporter instanceof AppUser ? $reporter : null)
            ->setReason(mb_substr(trim((string) $request->request->get('reason')), 0, 2000) ?: 'unspecified');

        $this->em->persist($report);
        $this->em->flush();

        $this->addFlash('notice', 'moderation.reported');

        return $this->redirectToRoute('vehicles_history', ['make' => $make, 'slug' => $slug]);
    }

    #[Route('/vehicles/moderation/resolve/{id}', name: 'vehicles_resolve_report', requirements: ['id' => '\d+'], priority: 10, methods: ['POST'])]
    #[IsGranted('ROLE_MODERATOR')]
    public function resolve(int $id, Request $request): Response
    {
        $report = $this->reports->find($id) ?? throw new NotFoundHttpException();

        if (!$this->isCsrfTokenValid('resolve'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $report->resolve($this->moderator());
        $this->em->flush();

        return $this->redirectToRoute('vehicles_moderation');
    }

    private function moderator(): AppUser
    {
        $user = $this->getUser();
        \assert($user instanceof AppUser);

        return $user;
    }
}
