<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\RevisionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/vehicles/login', name: 'vehicles_login', priority: 10, methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $utils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('vehicles_account');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $utils->getLastUsername(),
            'error' => $utils->getLastAuthenticationError(),
        ]);
    }

    /**
     * Never reached: the firewall intercepts `/vehicles/logout` before routing
     * gets here. The route is declared in config/routes.yaml, outside the
     * localised import, so templates can generate the form action rather than
     * hard-coding the path the firewall is configured with.
     */
    public function logout(): never
    {
        throw new \LogicException('Intercepted by the firewall.');
    }

    #[Route('/vehicles/account', name: 'vehicles_account', priority: 10, methods: ['GET'])]
    public function account(RevisionRepository $revisions): Response
    {
        $user = $this->getUser();
        \assert($user instanceof \App\Entity\AppUser);

        return $this->render('security/account.html.twig', [
            'account' => $user,
            'edits' => $revisions->findBy(['author' => $user], ['createdAt' => 'DESC'], 20),
        ]);
    }
}
