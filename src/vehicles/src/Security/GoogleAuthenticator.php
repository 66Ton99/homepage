<?php

declare(strict_types=1);

namespace App\Security;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use League\OAuth2\Client\Provider\GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * The half of the flow that runs when Google sends the reader back.
 *
 * A `SelfValidatingPassport`: there is no password to check here. What is
 * being trusted is the authorization code Google issued, which the bundle
 * exchanges for a token server-side over a connection Google authenticates.
 * The state parameter — the bundle's, tied to the session — is what stops
 * somebody replaying a code they did not obtain.
 */
final class GoogleAuthenticator extends OAuth2Authenticator
{
    use TargetPathTrait;

    public const string CHECK_ROUTE = 'google_check';

    public function __construct(
        private readonly ClientRegistry $clients,
        private readonly GoogleAccountResolver $resolver,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function supports(Request $request): bool
    {
        return self::CHECK_ROUTE === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        $client = $this->client();
        $accessToken = $this->fetchAccessToken($client);

        return new SelfValidatingPassport(
            new UserBadge($accessToken->getToken(), function () use ($client, $accessToken) {
                $google = $client->fetchUserFromToken($accessToken);
                \assert($google instanceof GoogleUser);

                return $this->resolver->resolve($google);
            }),
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        // Back where they were headed before the login page interrupted them.
        // That is also what carries the locale: a Ukrainian reader who clicked
        // through from /uk/vehicles lands back on /uk/vehicles, even though
        // this route itself has no locale.
        $target = $this->getTargetPath($request->getSession(), $firewallName);

        return new RedirectResponse($target ?? $this->urls->generate('vehicles_index'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return new RedirectResponse($this->urls->generate('vehicles_login'));
    }

    private function client(): OAuth2ClientInterface
    {
        return $this->clients->getClient('google');
    }
}
