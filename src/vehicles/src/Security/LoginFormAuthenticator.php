<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Written out rather than configured, because the login page exists twice.
 *
 * `form_login`'s `check_path` is compared against the matched route name, and
 * a localised route is named `vehicles_login.en` or `vehicles_login.uk` — one
 * configured name could only ever cover one language. Matching on the route's
 * *stem* covers both, and keeps `/uk/vehicles/login` from being a page that
 * renders but cannot log anybody in.
 */
final class LoginFormAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const string ROUTE = 'vehicles_login';

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function supports(Request $request): bool
    {
        $route = (string) $request->attributes->get('_route');

        return $request->isMethod('POST')
            && (self::ROUTE === $route || str_starts_with($route, self::ROUTE.'.'));
    }

    public function authenticate(Request $request): Passport
    {
        $email = trim((string) $request->request->get('email', ''));
        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return new Passport(
            new UserBadge($email),
            new PasswordCredentials((string) $request->request->get('password', '')),
            [new CsrfTokenBadge('authenticate', (string) $request->request->get('_csrf_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, mixed $token, string $firewallName): Response
    {
        // Back where they were headed before the login page interrupted them,
        // and to the index otherwise — never to the login page again.
        $target = $this->getTargetPath($request->getSession(), $firewallName);

        return new RedirectResponse($target ?? $this->urls->generate('vehicles_index'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return new RedirectResponse($this->getLoginUrl($request));
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urls->generate(self::ROUTE);
    }
}
