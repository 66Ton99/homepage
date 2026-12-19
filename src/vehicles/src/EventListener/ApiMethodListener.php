<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * `read-api` / *Attempting a write*: a write to any v1 endpoint is refused
 * with `405`, not with a `404` that would suggest the resource is missing.
 *
 * A listener rather than per-route `methods`, because routing answers `404`
 * for a path that exists under a different method once no route matches at
 * all — and "this resource is read-only" is a different answer from "there is
 * no such resource".
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 32)]
final class ApiMethodListener
{
    private const array READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (!str_starts_with($request->getPathInfo(), '/vehicles/api/')) {
            return;
        }

        if (\in_array($request->getMethod(), self::READ_METHODS, true)) {
            return;
        }

        $event->setResponse(new JsonResponse(
            [
                'error' => 'read_only',
                'message' => 'The v1 API is read-only. Writes go through the forms, which carry the revision, the edit summary and the abuse controls.',
            ],
            JsonResponse::HTTP_METHOD_NOT_ALLOWED,
            ['Allow' => implode(', ', self::READ_METHODS)],
        ));
    }
}
