<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\AppUser;
use App\Security\SpamGuard;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Every constraint here is declared once, on the server.
 *
 * The bundle turns this same metadata into the browser's rules, so there is no
 * second copy to drift: adding a constraint below is what changes what the
 * browser checks, and the server re-checks all of it either way.
 *
 * @extends AbstractType<AppUser>
 */
final class RegistrationType extends AbstractType
{
    public function __construct(private readonly SpamGuard $guard)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('displayName', TextType::class, [
                'label' => 'account.display_name',
                'help' => 'account.display_name_help',
            ])
            ->add('email', EmailType::class, [
                'label' => 'account.email',
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'first_options' => ['label' => 'account.password'],
                'second_options' => ['label' => 'account.password_again'],
                'invalid_message' => 'account.passwords_differ',
                'constraints' => [
                    new Assert\NotBlank(message: 'account.password_required'),
                    // Twelve rather than eight: this is the only credential the
                    // wiki holds, and length is the one rule that survives
                    // contact with how people actually choose passwords.
                    new Assert\Length(
                        min: 12,
                        max: 4096,
                        minMessage: 'account.password_short',
                    ),
                    new Assert\NotCompromisedPassword(message: 'account.password_compromised'),
                ],
            ]);

        $this->guard->addTo($builder);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AppUser::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'registration',
        ]);
    }
}
