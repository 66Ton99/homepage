<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AppUser;
use App\Form\RegistrationType;
use App\Repository\AppUserRepository;
use App\Security\EmailVerifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Registration, and the single-use link that turns it into edit rights.
 *
 * An account exists the moment somebody registers; it may *edit* only once the
 * link has been used. That split is why `AppUser::getRoles()` derives
 * `ROLE_EDITOR` from the verification timestamp rather than storing it: rights
 * cannot drift out of step with whether the address was ever confirmed.
 */
final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppUserRepository $users,
        private readonly EmailVerifier $verifier,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly RateLimiterFactoryInterface $registrationLimiter,
        private readonly RateLimiterFactoryInterface $verificationResendLimiter,
    ) {
    }

    #[Route('/vehicles/register', name: 'vehicles_register', priority: 10, methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('vehicles_account');
        }

        $user = new AppUser();
        $form = $this->createForm(RegistrationType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $this->registrationLimiter->create($request->getClientIp() ?? 'unknown')->consume();
            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
            }

            /** @var string $plain */
            $plain = $form->get('plainPassword')->getData();
            $user->setPassword($this->hasher->hashPassword($user, $plain));

            $this->em->persist($user);
            $this->em->flush();

            $this->verifier->send($user, $request->getLocale());

            return $this->render('security/check_email.html.twig', ['email' => $user->getEmail()]);
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/vehicles/verify/{id}/{token}', name: 'vehicles_verify', requirements: ['id' => '\d+', 'token' => '[a-f0-9]{64}'], priority: 10, methods: ['GET'])]
    public function verify(int $id, string $token): Response
    {
        $user = $this->users->find($id) ?? throw new NotFoundHttpException();

        if ($user->isVerified()) {
            $this->addFlash('notice', 'account.already_verified');

            return $this->redirectToRoute('vehicles_login');
        }

        if (!$this->verifier->verify($user, $token)) {
            // Wrong, expired and already spent all answer the same way. Telling
            // them apart would say whether a given link ever existed.
            return $this->render('security/verify_failed.html.twig', [
                'id' => $user->getId(),
            ], new Response(status: Response::HTTP_GONE));
        }

        $this->addFlash('notice', 'account.verified');

        return $this->redirectToRoute('vehicles_login');
    }

    #[Route('/vehicles/verify/{id}/resend', name: 'vehicles_verify_resend', requirements: ['id' => '\d+'], priority: 10, methods: ['POST'])]
    public function resend(int $id, Request $request): Response
    {
        $user = $this->users->find($id) ?? throw new NotFoundHttpException();

        // Per account, so somebody else's address cannot be used as a mail
        // cannon by anybody who can guess a numeric id.
        $limit = $this->verificationResendLimiter->create('user-'.$id)->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time());
        }

        if (!$user->isVerified()) {
            $this->verifier->send($user, $request->getLocale());
        }

        return $this->render('security/check_email.html.twig', ['email' => $user->getEmail()]);
    }
}
