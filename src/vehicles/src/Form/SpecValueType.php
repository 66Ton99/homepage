<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\SpecAttribute;
use App\Entity\Source;
use App\Entity\Vehicle;
use App\Entity\VehicleVariant;
use App\Enum\MeasurementConvention;
use App\Form\Model\SpecValueInput;
use App\Validator\SpecValue;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One row of the specification editor.
 *
 * Every row carries the same generated rules, prototype included — which is
 * what makes a row added after page load validate like the rows that were
 * there at render. The bundle's fixes for repeated fields and for one form
 * rendered several times are what make that work at all.
 *
 * @extends AbstractType<SpecValueInput>
 */
final class SpecValueType extends AbstractType
{
    public function __construct(private readonly RegistryOptions $registry)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $vehicle = $options['vehicle'];
        \assert($vehicle instanceof Vehicle || null === $vehicle);

        $builder
            ->add('attribute', EntityType::class, [
                'class' => SpecAttribute::class,
                'choice_label' => fn (SpecAttribute $a): string => $this->registry->rules($options['locale'])[$a->getSlug()]['label'] ?? $a->getSlug(),
                'group_by' => fn (SpecAttribute $a): string => 'group.'.$a->getGroup()->getSlug(),
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('a')
                    ->innerJoin('a.group', 'g')
                    ->orderBy('g.ord', 'ASC')
                    ->addOrderBy('a.ord', 'ASC'),
                // The option values are slugs rather than row ids, because the
                // browser's SpecValue constraint reads this select to find out
                // which rule applies to the row it sits in — and the registry
                // it was handed is keyed by slug. A numeric id would look up
                // nothing and silently check nothing.
                'choice_value' => 'slug',
                'placeholder' => 'edit.choose_attribute',
                'label' => 'vehicle.attribute',
                'attr' => ['data-spec-attribute' => ''],
            ])
            ->add('raw', TextType::class, [
                'required' => false,
                'label' => 'vehicle.value',
                'help' => 'edit.value_help',
                'attr' => ['data-spec-value' => ''],
            ])
            ->add('unknown', CheckboxType::class, [
                'required' => false,
                'label' => 'edit.unknown',
                'help' => 'edit.unknown_help',
                'attr' => ['data-spec-unknown' => ''],
            ])
            ->add('convention', EnumType::class, [
                'class' => MeasurementConvention::class,
                'choice_label' => static fn (MeasurementConvention $c): string => $c->labelKey(),
                'label' => 'edit.convention',
                'help' => 'edit.convention_help',
            ])
            ->add('source', EntityType::class, [
                'class' => Source::class,
                'choice_label' => 'title',
                'placeholder' => 'edit.choose_source',
                'label' => 'vehicle.source',
            ])
            ->add('note', TextareaType::class, [
                'required' => false,
                'label' => 'edit.note',
                'attr' => ['rows' => 2],
            ]);

        if (null !== $vehicle && $vehicle->getVariants()->count() > 0) {
            $builder->add('variant', EntityType::class, [
                'class' => VehicleVariant::class,
                'required' => false,
                'choices' => $vehicle->getVariants(),
                'choice_label' => 'name',
                'placeholder' => 'edit.all_variants',
                'label' => 'edit.variant',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SpecValueInput::class,
            'vehicle' => null,
            'locale' => 'en',
            'row_attr' => ['data-spec-row' => '', 'class' => 'spec-row'],
            // On the row, not on the value field: the rule needs the
            // attribute, the text and the unknown flag together, and only the
            // row has all three. The violation still lands on the value field.
            'constraints' => fn (\Symfony\Component\OptionsResolver\Options $options): array => [
                new SpecValue(attributes: $this->registry->rules($options['locale'])),
            ],
        ]);

        $resolver->setAllowedTypes('vehicle', ['null', Vehicle::class]);
        $resolver->setAllowedTypes('locale', 'string');
    }
}
