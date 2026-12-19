<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class IrcTopController extends AbstractController
{
    #[Route('/vehicles/irc_top', name: 'vehicles_irc_top', methods: ['GET'], priority: 10)]
    public function __invoke(Request $request): Response
    {
        return $this->render('vehicle/irc_top.html.twig', [
            'locale' => $request->getLocale(),
        ]);
    }
}
