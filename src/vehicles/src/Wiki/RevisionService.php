<?php

declare(strict_types=1);

namespace App\Wiki;

use App\Entity\AppUser;
use App\Entity\Revision;
use App\Entity\Vehicle;
use App\Enum\VehicleStatus;
use App\Repository\RevisionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Appends revisions, and puts old ones back.
 *
 * Every accepted write goes through {@see record()}. Nothing is ever deleted:
 * a rollback writes an old snapshot forward as a new revision, so the bad edit
 * stays in history with its author still attributed.
 */
final readonly class RevisionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private RevisionRepository $revisions,
        private SnapshotRestorer $restorer,
    ) {
    }

    /**
     * Record the vehicle's current state as a revision.
     *
     * Returns null when nothing changed — an edit that produces the snapshot
     * already on file appends no revision, and the caller tells the editor so.
     */
    public function record(
        Vehicle $vehicle,
        ?AppUser $author,
        string $summary,
        ?string $ipHash = null,
    ): ?Revision {
        $snapshot = VehicleSnapshot::of($vehicle);
        $parent = $vehicle->getCurrentRevision();

        if (null !== $parent && VehicleSnapshot::equal($parent->getSnapshot(), $snapshot)) {
            return null;
        }

        $revision = (new Revision())
            ->setVehicle($vehicle)
            ->setAuthor($author)
            ->setParent($parent)
            ->setSummary($summary)
            ->setSnapshot($snapshot)
            ->setIpHash($ipHash);

        $this->em->persist($revision);
        $vehicle->setCurrentRevision($revision);

        // A value that first appears in this edit points at it, so the
        // provenance panel can say which edit put the number on the page.
        foreach ($vehicle->getSpecValues() as $value) {
            if (null === $value->getIntroducedInRevision()) {
                $value->setIntroducedInRevision($revision);
            }
        }

        $this->em->flush();

        return $revision;
    }

    /**
     * Put an earlier revision back as a new one.
     *
     * `wiki-editing` / *Rollback*: the restore is itself a revision rather
     * than a deletion of history, marked as a rollback and naming what it
     * restored.
     */
    public function rollback(Vehicle $vehicle, Revision $target, AppUser $moderator, ?string $summary = null): Revision
    {
        $this->restorer->apply($vehicle, $target->getSnapshot());

        $revision = (new Revision())
            ->setVehicle($vehicle)
            ->setAuthor($moderator)
            ->setParent($vehicle->getCurrentRevision())
            ->setSummary($summary ?? \sprintf('Restored revision %d', $target->getId() ?? 0))
            ->setSnapshot(VehicleSnapshot::of($vehicle))
            ->setRestoredRevision($target);

        $this->em->persist($revision);
        $vehicle->setCurrentRevision($revision);
        $this->em->flush();

        return $revision;
    }

    /**
     * Undo everything one account wrote, in one action.
     *
     * Each vehicle it touched goes back to its last revision by anybody else,
     * and each restore is its own rollback revision. A vehicle the account
     * created outright has no unaffected revision to return to, so it is
     * removed — a status change, never a delete.
     *
     * @return list<Revision>
     */
    public function massRevert(AppUser $author, AppUser $moderator, string $reason): array
    {
        $written = [];

        foreach ($this->revisions->findVehiclesTouchedBy($author) as $vehicle) {
            $target = $this->revisions->findLastUnaffectedBy($vehicle, $author);

            if (null === $target) {
                $vehicle->setStatus(VehicleStatus::Removed);
                $written[] = $this->record(
                    $vehicle,
                    $moderator,
                    \sprintf('Removed: created by a reverted account (%s)', $reason),
                ) ?? throw new \LogicException('Removing a vehicle must change its snapshot.');
                continue;
            }

            $written[] = $this->rollback(
                $vehicle,
                $target,
                $moderator,
                \sprintf('Mass revert of %s: %s', $author->getDisplayName(), $reason),
            );
        }

        return $written;
    }

    public function diff(Revision $from, Revision $to): SnapshotDiff
    {
        return SnapshotDiff::between($from->getSnapshot(), $to->getSnapshot());
    }
}
