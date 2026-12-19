<?php

declare(strict_types=1);

namespace App\Form\Model;

use App\Entity\Make;
use App\Enum\PropulsionType;
use App\Enum\VehicleCategory;
use App\Enum\VehicleStatus;
use App\Validator\RestrictedMarkup;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the edit form edits.
 *
 * Not the entity: a submitted form becomes a snapshot, and the snapshot is
 * applied by the same {@see \App\Wiki\SnapshotRestorer} that a rollback and an
 * import use. Editing an entity graph directly would give the write path its
 * own third set of rules to get wrong.
 */
final class VehicleDraft
{
    #[Assert\NotNull(message: 'edit.make_required')]
    public ?Make $make = null;

    #[Assert\NotBlank(message: 'edit.name_required')]
    #[Assert\Length(max: 128)]
    public ?string $name = null;

    #[Assert\Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'edit.slug_format')]
    #[Assert\Length(max: 96)]
    public ?string $slug = null;

    #[Assert\Range(
        min: 1885,
        max: 2100,
        notInRangeMessage: 'edit.model_year_range',
    )]
    public ?int $modelYear = null;

    public VehicleCategory $category = VehicleCategory::Enduro;

    public PropulsionType $propulsion = PropulsionType::Electric;

    public VehicleStatus $status = VehicleStatus::Draft;

    #[Assert\Length(max: 400)]
    #[RestrictedMarkup]
    public ?string $intro = null;

    #[RestrictedMarkup]
    public ?string $body = null;

    /** @var list<SpecValueInput> */
    public array $values = [];

    /** @var list<VariantInput> */
    public array $variants = [];

    #[Assert\NotBlank(message: 'edit.summary_required')]
    #[Assert\Length(max: 255)]
    public ?string $summary = null;
}
