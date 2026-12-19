<?php

declare(strict_types=1);

namespace App\Form;

use App\Form\Model\VariantInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A power level, trim or market version, as the editor types it.
 *
 * @extends AbstractType<VariantInput>
 */
final class VariantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'edit.variant_name'])
            ->add('slug', TextType::class, ['label' => 'edit.variant_slug'])
            ->add('ord', IntegerType::class, ['label' => 'edit.order']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VariantInput::class,
            'row_attr' => ['data-variant-row' => '', 'class' => 'variant-row'],
        ]);
    }
}
