<?php

declare(strict_types=1);

namespace App\Tests\Wiki;

use App\Entity\AppUser;
use App\Entity\Vehicle;
use App\Enum\VehicleStatus;
use App\Import\FixtureImporter;
use App\Repository\RevisionRepository;
use App\Repository\VehicleRepository;
use App\Tests\Support\DatabaseTestCase;
use App\Wiki\RevisionService;
use App\Wiki\SnapshotDiff;
use App\Wiki\VehicleSnapshot;

final class RevisionServiceTest extends DatabaseTestCase
{
    private FixtureImporter $importer;
    private RevisionService $revisions;
    private VehicleRepository $vehicles;
    private RevisionRepository $revisionRepository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importer = self::getContainer()->get(FixtureImporter::class);
        $this->revisions = self::getContainer()->get(RevisionService::class);
        $this->vehicles = self::getContainer()->get(VehicleRepository::class);
        $this->revisionRepository = self::getContainer()->get(RevisionRepository::class);

        $this->importer->importFile(\dirname(__DIR__, 2).'/fixtures/stark-varg-ex-2025.yaml');
        $this->em->clear();
    }

    public function testImportingWritesOneRevisionCarryingTheWholeVehicle(): void
    {
        $vehicle = $this->stark();
        $revision = $vehicle->getCurrentRevision();

        self::assertNotNull($revision);
        self::assertSame(1, $this->revisionRepository->countFor($vehicle));
        self::assertNull($revision->getParent());
        self::assertSame('varg-ex-2025', $revision->getSnapshot()['vehicle']['slug']);
        self::assertCount(
            $vehicle->getSpecValues()->count(),
            $revision->getSnapshot()['values'],
            'the snapshot is complete, not a delta',
        );
    }

    /**
     * `import-provenance` / *Running the importer twice*: a second run on
     * unchanged fixtures creates no revision and leaves the database as it was.
     */
    public function testRunningTheImporterTwiceChangesNothing(): void
    {
        $before = $this->stark()->getCurrentRevision()?->getId();
        $this->em->clear();

        $result = $this->importer->importFile(\dirname(__DIR__, 2).'/fixtures/stark-varg-ex-2025.yaml');
        $this->em->clear();

        self::assertNull($result['revision'], 'nothing changed, so nothing was appended');
        self::assertSame(1, $this->revisionRepository->countFor($this->stark()));
        self::assertSame($before, $this->stark()->getCurrentRevision()?->getId());
    }

    /** `wiki-editing` / *Empty edit*. */
    public function testAnEditThatChangesNothingAppendsNoRevision(): void
    {
        $vehicle = $this->stark();

        self::assertNull($this->revisions->record($vehicle, $this->editor(), 'no change'));
        self::assertSame(1, $this->revisionRepository->countFor($vehicle));
    }

    /** `wiki-editing` / *Saving an edit*. */
    public function testAnEditAppendsARevisionAndKeepsTheOldOneReadable(): void
    {
        $vehicle = $this->stark();
        $first = $vehicle->getCurrentRevision();

        $vehicle->setName('VARG EX Alpha');
        $second = $this->revisions->record($vehicle, $this->editor(), 'Corrected the model name');

        self::assertNotNull($second);
        self::assertSame($first?->getId(), $second->getParent()?->getId());
        self::assertSame($second->getId(), $vehicle->getCurrentRevision()?->getId());
        self::assertSame('VARG EX', $first?->getSnapshot()['vehicle']['name'], 'the earlier revision still reads as it did');
    }

    /** `wiki-editing` / *Comparing revisions*. */
    public function testDiffListsChangedAttributesAndCountsTheRest(): void
    {
        $vehicle = $this->stark();
        $first = $vehicle->getCurrentRevision();

        $vehicle->setModelYear(2026);
        foreach ($vehicle->getSpecValues() as $value) {
            if ('wheelbase' === $value->getAttribute()->getSlug()) {
                $value->setValueCanonical(1.5)->setValueOriginal('150 cm');
            }
        }

        $second = $this->revisions->record($vehicle, $this->editor(), 'Two corrections');
        self::assertNotNull($second);
        self::assertNotNull($first);

        $diff = $this->revisions->diff($first, $second);

        self::assertFalse($diff->isEmpty());
        self::assertGreaterThan(0, $diff->unchanged, 'unchanged attributes are counted so the view can collapse them');

        $keys = array_column($diff->changes, 'key');
        self::assertContains('model_year', $keys);
        self::assertContains('wheelbase/-/none', $keys);
        self::assertNotContains('dry_weight/-/none', $keys);

        $wheelbase = $diff->section('values')[0];
        self::assertSame(SnapshotDiff::CHANGED, $wheelbase['kind']);
        self::assertSame('148.8 cm', $wheelbase['old']['original']);
        self::assertSame('150 cm', $wheelbase['new']['original']);
    }

    /** `wiki-editing` / *Reverting vandalism*. */
    public function testRollbackIsANewRevisionAndLeavesTheBadEditInHistory(): void
    {
        $vehicle = $this->stark();
        $good = $vehicle->getCurrentRevision();
        self::assertNotNull($good);

        $vandal = $this->editor('vandal@example.test', 'Vandal');
        $vehicle->setName('BEST BIKE EVER!!!');
        $bad = $this->revisions->record($vehicle, $vandal, 'improvements');
        self::assertNotNull($bad);

        $rollback = $this->revisions->rollback($vehicle, $good, $this->editor('mod@example.test', 'Moderator'));

        self::assertTrue($rollback->isRollback());
        self::assertSame($good->getId(), $rollback->getRestoredRevision()?->getId());
        self::assertSame('VARG EX', $vehicle->getName());
        self::assertSame(3, $this->revisionRepository->countFor($vehicle), 'the bad revision stays in history');
        self::assertSame($vandal->getId(), $bad->getAuthor()?->getId(), 'and keeps its author');
    }

    public function testRollbackRestoresValuesAndVariants(): void
    {
        $vehicle = $this->stark();
        $good = $vehicle->getCurrentRevision();
        self::assertNotNull($good);
        $goodValues = $vehicle->getSpecValues()->count();

        foreach ($vehicle->getSpecValues() as $value) {
            if ('dry_weight' === $value->getAttribute()->getSlug()) {
                $vehicle->removeSpecValue($value);
                $this->em->remove($value);
            }
        }
        $this->revisions->record($vehicle, $this->editor(), 'Removed the weight');
        $this->em->clear();

        $vehicle = $this->stark();
        self::assertSame($goodValues - 1, $vehicle->getSpecValues()->count());

        $target = $this->revisionRepository->find($good->getId());
        self::assertNotNull($target);
        $this->revisions->rollback($vehicle, $target, $this->editor('mod2@example.test', 'Moderator Two'));
        $this->em->clear();

        $restored = $this->stark();
        self::assertSame($goodValues, $restored->getSpecValues()->count());
        self::assertCount(2, $restored->getVariants());
        self::assertTrue(VehicleSnapshot::equal($good->getSnapshot(), VehicleSnapshot::of($restored)));
    }

    /** `wiki-editing` / *Mass revert*. */
    public function testMassRevertRestoresEveryVehicleOneAccountTouched(): void
    {
        $vehicle = $this->stark();
        $spammer = $this->editor('spam@example.test', 'Spammer');
        $moderator = $this->editor('mod3@example.test', 'Moderator Three');

        $vehicle->setName('buy cheap bikes');
        $this->revisions->record($vehicle, $spammer, 'spam');
        $vehicle->setModelYear(1999);
        $this->revisions->record($vehicle, $spammer, 'more spam');
        $this->em->clear();

        $written = $this->revisions->massRevert(
            $this->em->getRepository(AppUser::class)->findOneBy(['email' => 'spam@example.test']),
            $this->em->getRepository(AppUser::class)->findOneBy(['email' => 'mod3@example.test']),
            'spam',
        );
        $this->em->clear();

        self::assertCount(1, $written);
        $restored = $this->stark();
        self::assertSame('VARG EX', $restored->getName());
        self::assertSame(2025, $restored->getModelYear());
        self::assertTrue($restored->getCurrentRevision()?->isRollback());
    }

    /** `wiki-editing` / *No hard deletion*. */
    public function testRemovalIsAStatusChangeThatKeepsTheHistory(): void
    {
        $vehicle = $this->stark();
        $revisionsBefore = $this->revisionRepository->countFor($vehicle);

        $vehicle->setStatus(VehicleStatus::Removed);
        $this->revisions->record($vehicle, $this->editor('mod4@example.test', 'Moderator Four'), 'Bogus entry');
        $this->em->clear();

        $removed = $this->stark();
        self::assertSame(VehicleStatus::Removed, $removed->getStatus());
        self::assertFalse($removed->isPublished());
        self::assertSame($revisionsBefore + 1, $this->revisionRepository->countFor($removed));
    }

    /**
     * The comparison has to survive a database that reorders what it stores.
     *
     * MySQL's native JSON column sorts object keys; SQLite keeps the text as
     * written. Without canonicalising, the deployed wiki appended a revision
     * on every import while the local suite stayed green — so the reordering
     * is staged here explicitly rather than left to the engine under test.
     */
    public function testASnapshotIsUnchangedEvenIfTheDatabaseReordersItsKeys(): void
    {
        $vehicle = $this->stark();
        $snapshot = VehicleSnapshot::of($vehicle);

        self::assertTrue(VehicleSnapshot::equal($snapshot, self::reordered($snapshot)));

        // And the reordered copy really is a different encoding, or the
        // assertion above would be proving nothing.
        self::assertNotSame(json_encode($snapshot), json_encode(self::reordered($snapshot)));
    }

    /** A revision recorded from a reordered snapshot is still no revision. */
    public function testAnImportOverAReorderedStoredSnapshotAppendsNothing(): void
    {
        $vehicle = $this->stark();
        $revision = $vehicle->getCurrentRevision();
        self::assertNotNull($revision);

        // What MySQL would have handed back.
        $revision->setSnapshot(self::reordered($revision->getSnapshot()));
        $this->em->flush();

        self::assertNull(
            $this->revisions->record($vehicle, $this->editor(), 'reimport'),
            'the same content in a different key order is the same content',
        );
    }

    /**
     * Every string-keyed map reversed, recursively — the cheapest way to be a
     * different encoding of the same data.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function reordered(array $value): array
    {
        $out = array_is_list($value) ? $value : array_reverse($value, preserve_keys: true);

        foreach ($out as $key => $item) {
            if (\is_array($item)) {
                $out[$key] = self::reordered($item);
            }
        }

        return $out;
    }

    private function stark(): Vehicle
    {
        $vehicle = $this->vehicles->findByPath('stark', 'varg-ex-2025');
        self::assertNotNull($vehicle);

        return $vehicle;
    }

    private function editor(string $email = 'editor@example.test', string $name = 'Editor'): AppUser
    {
        $existing = $this->em->getRepository(AppUser::class)->findOneBy(['email' => $email]);
        if (null !== $existing) {
            return $existing;
        }

        $user = (new AppUser())
            ->setEmail($email)
            ->setDisplayName($name)
            ->setPassword('x');
        $user->verify();

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
