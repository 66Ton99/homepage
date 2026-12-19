<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AppUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Runs on every authenticated request, not only at login.
 *
 * `accounts` / *Blocking mid-session*: blocking an account has to end its
 * sessions rather than take effect at its next login. Symfony calls
 * {@see checkPostAuth()} while refreshing the user from the session on each
 * request, so throwing here is what makes the next request the last one.
 */
final class AccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        $this->refuseIfBlocked($user);
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        $this->refuseIfBlocked($user);
    }

    private function refuseIfBlocked(UserInterface $user): void
    {
        if ($user instanceof AppUser && $user->isBlocked()) {
            throw new CustomUserMessageAccountStatusException('account.blocked');
        }
    }
}
