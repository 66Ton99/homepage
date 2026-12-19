<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Two cheap checks that cost a reader nothing and an unattended script most of
 * its throughput.
 *
 * `accounts` / *No third-party challenge*: these run entirely on this host. A
 * CAPTCHA would put a third-party script on a site that ships none and would
 * be the only cross-origin request on the page.
 *
 * Neither check is a wall — a script that renders the page and waits defeats
 * both. They are there to make the cheap attack uneconomic; the rate limiter
 * is what bounds the expensive one.
 */
final readonly class SpamGuard
{
    /**
     * A human cannot read a registration form, decide, type and submit in less
     * than this. Generous on purpose: a false positive here refuses a real
     * person, which is worse than letting a patient script through.
     */
    public const int MIN_SECONDS = 3;

    /** How long a rendered form stays submittable. */
    private const int MAX_SECONDS = 7200;

    public function __construct(
        private string $secret,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Add the honeypot and the timestamp to a form.
     *
     * The honeypot is a real text field, not a hidden one: `type=hidden` is
     * exactly what a form-filler skips, and a visually hidden text input named
     * something plausible is what it does not.
     */
    /** @param FormBuilderInterface<mixed> $builder */
    public function addTo(FormBuilderInterface $builder, int $minSeconds = self::MIN_SECONDS): void
    {
        $builder
            ->add('website', TextType::class, [
                'required' => false,
                'mapped' => false,
                'label' => 'form.website',
                'attr' => [
                    'autocomplete' => 'off',
                    'tabindex' => '-1',
                    'class' => 'honeypot',
                ],
                'row_attr' => ['class' => 'honeypot-row', 'aria-hidden' => 'true'],
            ])
            ->add('openedAt', HiddenType::class, [
                'mapped' => false,
                'data' => $this->stamp(),
            ])
            ->addEventListener(
                FormEvents::POST_SUBMIT,
                function (FormEvent $event) use ($minSeconds): void {
                    $form = $event->getForm();

                    if ('' !== (string) $form->get('website')->getData()) {
                        // Nothing a reader can see was filled in, so say
                        // nothing useful back.
                        $form->addError($this->error('form.rejected'));

                        return;
                    }

                    foreach ($this->problems((string) $form->get('openedAt')->getData(), $minSeconds) as $problem) {
                        $form->addError($this->error($problem));
                    }
                },
            );
    }

    private function error(string $key): FormError
    {
        return new FormError($this->translator->trans($key, [], 'validators'));
    }

    /** `<issued at>.<hmac>` — unforgeable, so an old stamp cannot be replayed. */
    public function stamp(?int $now = null): string
    {
        $issued = $now ?? time();

        return $issued.'.'.$this->sign($issued);
    }

    /** @return list<string> translation keys for what is wrong, empty if nothing is */
    public function problems(string $stamp, int $minSeconds = self::MIN_SECONDS, ?int $now = null): array
    {
        $now ??= time();
        [$issued, $signature] = array_pad(explode('.', $stamp, 2), 2, '');

        if (!ctype_digit($issued) || !hash_equals($this->sign((int) $issued), $signature)) {
            return ['form.rejected'];
        }

        $age = $now - (int) $issued;

        if ($age < $minSeconds) {
            return ['form.too_fast'];
        }

        if ($age > self::MAX_SECONDS) {
            return ['form.expired'];
        }

        return [];
    }

    private function sign(int $issued): string
    {
        return hash_hmac('sha256', 'form-opened-at:'.$issued, $this->secret);
    }
}
