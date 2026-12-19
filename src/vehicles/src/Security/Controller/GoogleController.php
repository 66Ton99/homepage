<?php

declare(strict_types=1);

namespace App\Security\Controller;

use App\Security\GoogleAuthenticator;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Where the Google flow starts and ends.
 *
 * Both routes live outside the localised import, so Google has exactly one
 * redirect URI to know about. The reader's language is not lost by that: the
 * page they came from is remembered on the way out and returned to on the way
 * back.
 */
final class GoogleController extends AbstractController
{
    use TargetPathTrait;

    public function __construct(private readonly ClientRegistry $clients)
    {
    }

    #[Route('/vehicles/connect/google', name: 'google_connect', methods: ['GET'])]
    public function connect(Request $request): Response
    {
        $this->refuseIfNotConfigured();

        if ($this->getUser()) {
            return $this->redirectToRoute('vehicles_account');
        }

        // Remember where they were, unless the login page put a target there
        // already — that one is better, because it is where they were actually
        // trying to go.
        if (null === $this->getTargetPath($request->getSession(), 'main')) {
            $referer = (string) $request->headers->get('referer');
            if (self::isOwnPage($referer, $request)) {
                $this->saveTargetPath($request->getSession(), 'main', $referer);
            }
        }

        // "email" and "profile" and nothing else. The wiki needs an address it
        // can reach an editor at and a name to put beside their edits; asking
        // for more would be asking for what it has no use for.
        return $this->clients->getClient('google')->redirect(['email', 'profile'], []);
    }

    /**
     * Never reached: the firewall's GoogleAuthenticator claims this route. The
     * route exists so the bundle can generate the redirect URI and so the
     * template can link to it.
     */
    #[Route('/vehicles/connect/google/check', name: GoogleAuthenticator::CHECK_ROUTE, methods: ['GET'])]
    public function check(): never
    {
        throw new \LogicException('Intercepted by the firewall.');
    }

    /**
     * A deployment with no Google credentials has no Google sign-in. Answering
     * 404 rather than throwing keeps a probe from learning anything, and keeps
     * a checkout without credentials from looking broken.
     */
    private function refuseIfNotConfigured(): void
    {
        if ('' === (string) $this->getParameter('app.google_client_id')) {
            throw new NotFoundHttpException();
        }
    }

    private static function isOwnPage(string $referer, Request $request): bool
    {
        if ('' === $referer) {
            return false;
        }

        $host = parse_url($referer, \PHP_URL_HOST);

        return $host === $request->getHost();
    }
}
