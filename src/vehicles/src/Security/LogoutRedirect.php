<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Sends somebody back to the index they came from.
 *
 * Logout is one endpoint rather than two: it is an action, not a page, and the
 * firewall matches it by path. That would strand a Ukrainian reader on the
 * English index, so the form carries the locale it was rendered in and this
 * puts them back on their own.
 */
final readonly class LogoutRedirect implements EventSubscriberInterface
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    /** @return array<class-string, string> */
    public static function getSubscribedEvents(): array
    {
        return [LogoutEvent::class => 'onLogout'];
    }

    public function onLogout(LogoutEvent $event): void
    {
        $locale = (string) $event->getRequest()->request->get('_locale', 'en');
        $locale = \in_array($locale, ['en', 'uk'], true) ? $locale : 'en';

        $event->setResponse(new RedirectResponse(
            $this->urls->generate('vehicles_index', ['_locale' => $locale]),
        ));
    }
}
