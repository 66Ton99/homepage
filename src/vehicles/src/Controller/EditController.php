<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AppUser;
use App\Entity\Vehicle;
use App\Entity\VehicleSlugAlias;
use App\Enum\VehicleStatus;
use App\Form\Model\VehicleDraft;
use App\Form\VehicleType;
use App\Repository\VehicleRepository;
use App\Security\EditThrottle;
use App\Spec\Exception\ValueParseException;
use App\Wiki\DraftMapper;
use App\Wiki\RevisionService;
use App\Wiki\SnapshotRestorer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Creating a vehicle and editing one.
 *
 * Both end in the same three lines: build a snapshot, apply it, record a
 * revision. `IsGranted` on top of the `access_control` patterns in
 * `security.yaml` is not redundant — a direct POST is refused by whichever
 * check it meets first, and neither depends on what the UI showed.
 */
final class EditController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly VehicleRepository $vehicles,
        private readonly DraftMapper $mapper,
        private readonly SnapshotRestorer $restorer,
        private readonly RevisionService $revisions,
        private readonly EditThrottle $throttle,
    ) {
    }

    #[Route('/vehicles/new', name: 'vehicles_new', priority: 10, methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_EDITOR')]
    public function create(Request $request): Response
    {
        $draft = new VehicleDraft();
        $form = $this->createForm(VehicleType::class, $draft, [
            'locale' => $request->getLocale(),
            'can_moderate' => $this->isGranted('ROLE_MODERATOR'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $author = $this->author();
            $this->guardRate($author, $request);

            $slug = $this->mapper->slugFor($draft);
            $make = $draft->make;

            if (null !== $make && null !== $this->vehicles->findByPath($make->getSlug(), $slug)) {
                // Named, so the editor can see what they collided with rather
                // than guessing at "already exists".
                $form->get('slug')->addError(new FormError(
                    $this->translator()->trans('edit.slug_taken', ['%slug%' => $make->getSlug().'/'.$slug], 'validators'),
                ));
            } else {
                $vehicle = (new Vehicle())->setMake($make)->setSlug($slug)->setName((string) $draft->name);
                $this->em->persist($vehicle);
                $this->em->flush();

                try {
                    return $this->save($vehicle, $draft, $author, $request);
                } catch (ValueParseException $e) {
                    $form->addError(new FormError($e->getMessage()));
                }
            }
        }

        return $this->render('vehicle/edit.html.twig', [
            'form' => $form,
            'vehicle' => null,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route(
        '/vehicles/{make}/{slug}/edit',
        name: 'vehicles_edit',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['GET', 'POST'],
    )]
    #[IsGranted('ROLE_EDITOR')]
    public function edit(string $make, string $slug, Request $request): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug) ?? throw new NotFoundHttpException();

        if (VehicleStatus::Removed === $vehicle->getStatus() && !$this->isGranted('ROLE_MODERATOR')) {
            throw new NotFoundHttpException();
        }

        $locale = $request->getLocale();
        $draft = $this->mapper->toDraft($vehicle, $locale);

        $form = $this->createForm(VehicleType::class, $draft, [
            'vehicle' => $vehicle,
            'locale' => $locale,
            'can_moderate' => $this->isGranted('ROLE_MODERATOR'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $author = $this->author();
            $this->guardRate($author, $request);

            try {
                return $this->save($vehicle, $draft, $author, $request);
            } catch (ValueParseException $e) {
                // The row constraint should have caught this. If it did not,
                // the editor gets an error rather than a stack trace.
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('vehicle/edit.html.twig', [
            'form' => $form,
            'vehicle' => $vehicle,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * The whole write path: snapshot, apply, record.
     *
     * A submission that produces the snapshot already on file appends nothing
     * and says so — an empty edit is not a revision.
     */
    private function save(Vehicle $vehicle, VehicleDraft $draft, AppUser $author, Request $request): Response
    {
        $snapshot = $this->mapper->toSnapshot($draft, $vehicle, $request->getLocale());

        $this->restorer->apply($vehicle, $snapshot);

        $revision = $this->revisions->record(
            $vehicle,
            $author,
            (string) $draft->summary,
            $this->ipHash($request),
        );

        $this->addFlash('notice', null === $revision ? 'edit.nothing_changed' : 'edit.saved');

        return $this->redirectToRoute('vehicles_show', [
            'make' => $vehicle->getMake()->getSlug(),
            'slug' => $vehicle->getSlug(),
        ]);
    }

    /**
     * Rename a published vehicle, leaving the old slug answering permanently.
     *
     * A moderator action, and never a side effect of an ordinary edit: the
     * whole promise of a stable slug is that nobody trips over it.
     */
    #[Route(
        '/vehicles/{make}/{slug}/rename',
        name: 'vehicles_rename',
        requirements: ['make' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+'],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_MODERATOR')]
    public function rename(string $make, string $slug, Request $request): Response
    {
        $vehicle = $this->vehicles->findByPath($make, $slug) ?? throw new NotFoundHttpException();

        if (!$this->isCsrfTokenValid('rename'.$vehicle->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $wanted = trim((string) $request->request->get('slug'));

        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $wanted) || $wanted === $vehicle->getSlug()) {
            $this->addFlash('notice', 'moderation.bad_slug');

            return $this->redirectToRoute('vehicles_show', ['make' => $make, 'slug' => $slug]);
        }

        if (null !== $this->vehicles->findByPath($make, $wanted) || null !== $this->vehicles->findByFormerPath($make, $wanted)) {
            // Never reassigned, not even to the vehicle that used to hold it.
            $this->addFlash('notice', 'moderation.slug_taken');

            return $this->redirectToRoute('vehicles_show', ['make' => $make, 'slug' => $slug]);
        }

        $alias = (new VehicleSlugAlias())
            ->setMake($vehicle->getMake())
            ->setSlug($vehicle->getSlug())
            ->setVehicle($vehicle);

        $vehicle->setSlug($wanted);

        $this->em->persist($alias);
        $this->em->flush();

        $this->revisions->record($vehicle, $this->author(), 'Renamed to '.$wanted, $this->ipHash($request));

        return $this->redirectToRoute('vehicles_show', ['make' => $make, 'slug' => $wanted]);
    }

    private function author(): AppUser
    {
        $user = $this->getUser();
        \assert($user instanceof AppUser);

        return $user;
    }

    /**
     * A throttled write is refused with a retry-after and touches nothing:
     * existing revisions are not the throttle's business.
     */
    private function guardRate(AppUser $author, Request $request): void
    {
        $limit = $this->throttle->consume($author, $request);

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }
    }

    /**
     * Keyed, so the stored value recognises a repeat offender without being a
     * record of where readers live.
     */
    private function ipHash(Request $request): ?string
    {
        $ip = $request->getClientIp();

        return null === $ip ? null : hash_hmac('sha256', $ip, $this->getParameter('kernel.secret'));
    }

    private function translator(): TranslatorInterface
    {
        /** @var TranslatorInterface $translator */
        $translator = $this->container->get('translator');

        return $translator;
    }

    /** @return array<string, string> */
    public static function getSubscribedServices(): array
    {
        return array_merge(parent::getSubscribedServices(), [
            'translator' => TranslatorInterface::class,
        ]);
    }
}
