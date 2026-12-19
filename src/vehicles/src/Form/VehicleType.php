<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Make;
use App\Entity\Vehicle;
use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Form\Model\VehicleDraft;
use App\Security\SpamGuard;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Create and edit, one form type.
 *
 * The slug is editable only while the vehicle is new: a published slug never
 * changes silently, and renaming one is a moderator action that leaves a
 * permanent redirect behind.
 *
 * @extends AbstractType<VehicleDraft>
 */
final class VehicleType extends AbstractType
{
    public function __construct(private readonly SpamGuard $guard)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $vehicle = $options['vehicle'];
        \assert($vehicle instanceof Vehicle || null === $vehicle);

        $builder
            ->add('make', EntityType::class, [
                'class' => Make::class,
                'choice_label' => 'name',
                'placeholder' => 'edit.choose_make',
                'label' => 'search.make',
            ])
            ->add('name', TextType::class, ['label' => 'edit.model_name'])
            ->add('modelYear', IntegerType::class, [
                'required' => false,
                'label' => 'filter.year',
                'help' => 'edit.model_year_help',
            ])
            ->add('category', EnumType::class, [
                'class' => VehicleCategory::class,
                'choice_label' => static fn (VehicleCategory $c): string => $c->labelKey(),
                'label' => 'filter.category',
            ])
            ->add('propulsion', EnumType::class, [
                'class' => PropulsionType::class,
                'choice_label' => static fn (PropulsionType $p): string => $p->labelKey(),
                'label' => 'filter.propulsion',
            ])
            ->add('intro', TextareaType::class, [
                'required' => false,
                'label' => 'edit.intro',
                'help' => 'edit.markup_help',
                'attr' => ['rows' => 3],
            ])
            ->add('body', TextareaType::class, [
                'required' => false,
                'label' => 'edit.body',
                'help' => 'edit.markup_help',
            ])
            ->add('variants', CollectionType::class, [
                'entry_type' => VariantType::class,
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'label' => 'edit.variants',
            ])
            ->add('values', CollectionType::class, [
                'entry_type' => SpecValueType::class,
                'entry_options' => [
                    'vehicle' => $vehicle,
                    'locale' => $options['locale'],
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'label' => 'edit.values',
            ])
            ->add('summary', TextType::class, [
                'label' => 'edit.summary',
                'help' => 'edit.summary_help',
            ]);

        if (null === $vehicle) {
            $builder->add('slug', TextType::class, [
                'required' => false,
                'label' => 'edit.slug',
                'help' => 'edit.slug_help',
            ]);
        }

        if ($options['can_moderate']) {
            $builder->add('status', EnumType::class, [
                'class' => VehicleStatus::class,
                'choice_label' => static fn (VehicleStatus $s): string => 'status.'.$s->value,
                'label' => 'edit.status',
            ]);
        }

        // An edit is slower to compose than a registration, so the floor is
        // lower: the check is there to catch a script that never rendered the
        // page, not to time a human being.
        $this->guard->addTo($builder, 1);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VehicleDraft::class,
            'vehicle' => null,
            'locale' => 'en',
            'can_moderate' => false,
            'csrf_token_id' => 'vehicle_edit',
        ]);

        $resolver->setAllowedTypes('vehicle', ['null', Vehicle::class]);
        $resolver->setAllowedTypes('locale', 'string');
        $resolver->setAllowedTypes('can_moderate', 'bool');
    }
}
