<?php

declare(strict_types=1);

namespace App\Form\Model;

use Symfony\Component\Validator\Constraints as Assert;

/** A power level, trim or market version, as the editor types it. */
final class VariantInput
{
    #[Assert\NotBlank(message: 'edit.variant_slug_required')]
    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'edit.slug_format')]
    #[Assert\Length(max: 64)]
    public ?string $slug = null;

    #[Assert\NotBlank(message: 'edit.variant_name_required')]
    #[Assert\Length(max: 96)]
    public ?string $name = null;

    public int $ord = 0;
}
