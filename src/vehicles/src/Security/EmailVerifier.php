<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AppUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Issues and spends the single-use link that turns a registration into an
 * account that may edit.
 *
 * Deliverable here because the host already relays SMTP towards OCI Email
 * Delivery; the application only ever hands Symfony's mailer a message.
 */
final readonly class EmailVerifier
{
    /**
     * Long enough to survive a mail queue and a night's sleep, short enough
     * that an old mail in a mailbox is not a standing key.
     */
    public const string LIFETIME = '+24 hours';

    public function __construct(
        private EntityManagerInterface $em,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private string $senderAddress,
    ) {
    }

    /** @return string the token, for a test to spend; never logged */
    public function send(AppUser $user, string $locale): string
    {
        $token = bin2hex(random_bytes(32));
        $user->startVerification($token, new \DateTimeImmutable(self::LIFETIME));
        $this->em->flush();

        $url = $this->urls->generate('vehicles_verify', [
            'id' => $user->getId(),
            'token' => $token,
            '_locale' => $locale,
        ], UrlGeneratorInterface::ABSOLUTE_URL);

        $this->mailer->send(
            (new TemplatedEmail())
                ->from(new Address($this->senderAddress, '66ton99.org.ua'))
                ->to(new Address($user->getEmail(), $user->getDisplayName()))
                ->subject($this->translator->trans('account.verify_subject', locale: $locale))
                ->htmlTemplate('email/verify.html.twig')
                ->textTemplate('email/verify.txt.twig')
                ->locale($locale)
                ->context([
                    'name' => $user->getDisplayName(),
                    'url' => $url,
                    'hours' => 24,
                ]),
        );

        return $token;
    }

    /**
     * Spend a link.
     *
     * A token that is wrong, expired or already spent all fail the same way:
     * telling the difference apart would say whether an account exists.
     */
    public function verify(AppUser $user, string $token): bool
    {
        if (!$user->verificationMatches($token)) {
            return false;
        }

        $user->completeVerification();
        $this->em->flush();

        return true;
    }
}
