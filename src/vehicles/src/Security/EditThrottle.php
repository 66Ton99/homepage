<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AppUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\RateLimit;

/**
 * How often one account may write.
 *
 * `accounts` / *Abuse control*: rate-limited per account and per IP, with new
 * accounts limited more tightly than established ones. Exceeding it refuses
 * the write with a retry-after and leaves existing revisions untouched — a
 * throttle is not a rollback.
 */
final readonly class EditThrottle
{
    public function __construct(
        private RateLimiterFactoryInterface $editNewAccountLimiter,
        private RateLimiterFactoryInterface $editEstablishedLimiter,
    ) {
    }

    /**
     * Consume one edit's worth of budget.
     *
     * Keyed by account *and* by IP: one account across many addresses is still
     * one account, and many fresh accounts behind one address are still one
     * address.
     */
    public function consume(AppUser $author, Request $request): RateLimit
    {
        $factory = $author->isNew() ? $this->editNewAccountLimiter : $this->editEstablishedLimiter;

        $perAccount = $factory->create('user-'.$author->getId())->consume();
        $perAddress = $factory->create('ip-'.($request->getClientIp() ?? 'unknown'))->consume();

        // Report whichever is the binding constraint, so the retry-after the
        // reader is shown is the one that actually applies to them.
        return $perAccount->isAccepted() ? $perAddress : $perAccount;
    }
}
