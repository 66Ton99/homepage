<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Whether this deployment offers Google sign-in.
 *
 * A checkout without credentials is a working site with one fewer way in, not
 * a broken button — so the template asks rather than assuming.
 */
final class SignInOptions extends AbstractExtension
{
    /**
     * Nullable because `%env(default::…)%` resolves an unset variable to null,
     * and "unset" and "set but empty" mean the same thing here: no Google.
     */
    public function __construct(private readonly ?string $googleClientId)
    {
    }

    /** @return list<TwigFunction> */
    public function getFunctions(): array
    {
        return [new TwigFunction('google_sign_in_available', $this->googleAvailable(...))];
    }

    public function googleAvailable(): bool
    {
        return '' !== trim((string) $this->googleClientId);
    }
}
