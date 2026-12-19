<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AppUser;
use App\Entity\Vehicle;
use App\Repository\RevisionRepository;
use App\Repository\VehicleRepository;
use App\Security\SpamGuard;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\DomCrawler\Form;

/**
 * `forms-validation` and `wiki-editing`, through the form an editor actually
 * uses.
 */
final class EditControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->importSeeds();
    }

    /** `forms-validation` / *No-JS edit*: server errors, next to the fields, input kept. */
    public function testAnInvalidSubmissionRerendersWithErrorsAndKeepsWhatWasTyped(): void
    {
        $form = $this->openEditForm();
        $form['vehicle[name]'] = '';
        $form['vehicle[summary]'] = 'Trying to blank the name';

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.field.has-error .form-errors');
        self::assertSame(
            'Trying to blank the name',
            $crawler->filter('#vehicle_summary')->attr('value'),
            'the submitted input comes back rather than being thrown away',
        );
    }

    /** `forms-validation` / *Server validation is authoritative*. */
    public function testAValueOutsideTheAttributeRangeIsRefusedByTheServer(): void
    {
        $form = $this->openEditForm();

        // 910 metres of seat height. The unit was left off, which is exactly
        // what the registry's bounds are there to catch.
        $index = $this->rowIndexFor($form, 'seat_height');
        $form["vehicle[values][{$index}][raw]"] = '910';
        $form['vehicle[summary]'] = 'Seat height without a unit';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'outside the range');
        self::assertSame(910.0, $this->seatHeightMillimetres(), 'and nothing was written');
    }

    public function testAValueThatDoesNotReadAsItsTypeIsRefused(): void
    {
        $form = $this->openEditForm();
        $index = $this->rowIndexFor($form, 'secondary_gear_ratio');
        $form["vehicle[values][{$index}][raw]"] = 'quite tall';
        $form['vehicle[summary]'] = 'Nonsense ratio';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'does not read as');
    }

    /** A good edit lands, verbatim original and all. */
    public function testAGoodEditIsSavedAsARevision(): void
    {
        $form = $this->openEditForm();
        $index = $this->rowIndexFor($form, 'seat_height');
        $form["vehicle[values][{$index}][raw]"] = '915 MM';
        $form['vehicle[summary]'] = 'Corrected the seat height';

        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->em->clear();

        $vehicle = $this->ktm();
        self::assertSame('Corrected the seat height', $vehicle->getCurrentRevision()?->getSummary());
        self::assertEqualsWithDelta(915.0, $this->seatHeightMillimetres(), 0.001);

        foreach ($vehicle->getSpecValues() as $value) {
            if ('seat_height' === $value->getAttribute()->getSlug()) {
                self::assertSame('915 MM', $value->getValueOriginal(), 'the citation keeps what was typed');
            }
        }
    }

    /** `wiki-editing` / *Empty edit*. */
    public function testASubmissionThatChangesNothingRecordsNoRevision(): void
    {
        $revisions = self::getContainer()->get(RevisionRepository::class);
        $before = $revisions->countFor($this->ktm());

        $form = $this->openEditForm();
        $form['vehicle[summary]'] = 'No change at all';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->em->clear();

        self::assertSame($before, $revisions->countFor($this->ktm()));
    }

    /** `wiki-editing` / *Markup injection*. */
    public function testProseCannotCarryHtml(): void
    {
        $form = $this->openEditForm();
        $form['vehicle[body]'] = '<script>alert(1)</script>';
        $form['vehicle[summary]'] = 'Trying an injection';

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'HTML is not accepted');
    }

    /** `spec-model` / *Unknown values*: unknown is a state the form can set. */
    public function testAValueCanBeMarkedUnknownFromTheForm(): void
    {
        $form = $this->openEditForm();
        $index = $this->rowIndexFor($form, 'seat_height');
        $unknown = $form["vehicle[values][{$index}][unknown]"];
        \assert($unknown instanceof \Symfony\Component\DomCrawler\Field\ChoiceFormField);
        $unknown->tick();
        $form["vehicle[values][{$index}][raw]"] = '';
        $form['vehicle[summary]'] = 'KTM never published this after all';

        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->em->clear();

        foreach ($this->ktm()->getSpecValues() as $value) {
            if ('seat_height' === $value->getAttribute()->getSlug()) {
                self::assertTrue($value->isUnknown());
                self::assertNull($value->getValueCanonical());
            }
        }
    }

    /** `accounts` / *Direct POST without rights*, at the write route itself. */
    public function testAnUnverifiedAccountPostingDirectlyIsRefused(): void
    {
        $this->makeUser('nope@example.test', 'Unverified Poster', verified: false);
        $this->logIn('nope@example.test');

        $this->client->request('POST', '/vehicles/ktm/freeride-e-2027/edit', [
            'vehicle' => ['name' => 'Whatever', 'summary' => 'sneaking in'],
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    /** `accounts` / *Edit flood*. */
    public function testANewAccountIsThrottledHarderAndItsRevisionsSurvive(): void
    {
        $this->makeUser('fresh@example.test', 'Fresh Account');
        $this->logIn('fresh@example.test');

        $revisions = self::getContainer()->get(RevisionRepository::class);
        $before = $revisions->countFor($this->ktm());

        // Eight is a new account's hourly budget; the ninth is refused.
        for ($i = 0; $i < 8; ++$i) {
            $form = $this->openEditForm(logIn: false);
            $index = $this->rowIndexFor($form, 'seat_height');
            $form["vehicle[values][{$index}][raw]"] = (910 + $i).' MM';
            $form['vehicle[summary]'] = 'Edit '.$i;
            $this->client->submit($form);
            self::assertResponseRedirects();
        }

        $form = $this->openEditForm(logIn: false);
        $form['vehicle[summary]'] = 'One too many';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(429);
        $this->em->clear();
        self::assertGreaterThan($before, $revisions->countFor($this->ktm()), 'the edits that were accepted stand');
    }

    /** A honeypot on the edit form works exactly as it does on registration. */
    public function testAFilledHoneypotOnTheEditFormWritesNothing(): void
    {
        $revisions = self::getContainer()->get(RevisionRepository::class);
        $before = $revisions->countFor($this->ktm());

        $form = $this->openEditForm();
        $form['vehicle[website]'] = 'https://buy-things.test';
        $form['vehicle[summary]'] = 'Spam';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $this->em->clear();
        self::assertSame($before, $revisions->countFor($this->ktm()));
    }

    /** `vehicle-catalog` / *Creating a vehicle* and *Duplicate slug*. */
    public function testCreatingAVehicleAndThenCollidingWithItsSlug(): void
    {
        $this->makeUser('creator@example.test', 'Creator');
        $this->logIn('creator@example.test');

        $crawler = $this->client->request('GET', '/vehicles/new');
        $form = $crawler->selectButton('Save')->form();
        $form['vehicle[make]'] = (string) $this->ktm()->getMake()->getId();
        $form['vehicle[name]'] = 'Freeride E';
        $form['vehicle[slug]'] = 'freeride-e-2027';
        $form['vehicle[summary]'] = 'Duplicate';
        $form['vehicle[openedAt]'] = $this->stamp();

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-errors', 'ktm/freeride-e-2027');
    }

    private function openEditForm(bool $logIn = true): Form
    {
        if ($logIn) {
            $this->makeUser('editor@example.test', 'An Editor');
            $this->logIn('editor@example.test');
        }

        $crawler = $this->client->request('GET', '/vehicles/ktm/freeride-e-2027/edit');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Save')->form();
        $form['vehicle[openedAt]'] = $this->stamp();

        return $form;
    }

    /**
     * Which collection index holds the row for this attribute.
     *
     * Matched on the slug, because that is what the attribute select's options
     * are valued by — the browser's own constraint looks the row's rule up by
     * slug, and a numeric id would find nothing.
     */
    private function rowIndexFor(Form $form, string $slug): int
    {
        for ($i = 0; $i < 100; ++$i) {
            $field = "vehicle[values][{$i}][attribute]";
            if (!$form->has($field)) {
                continue;
            }

            if ($slug === $form[$field]->getValue()) {
                return $i;
            }
        }

        self::fail('no row for '.$slug);
    }

    private function seatHeightMillimetres(): float
    {
        $this->em->clear();

        foreach ($this->ktm()->getSpecValues() as $value) {
            if ('seat_height' === $value->getAttribute()->getSlug()) {
                return round((float) $value->getValueCanonical() * 1000, 6);
            }
        }

        self::fail('no seat height');
    }

    private function ktm(): Vehicle
    {
        $vehicle = self::getContainer()->get(VehicleRepository::class)->findByPath('ktm', 'freeride-e-2027');
        self::assertNotNull($vehicle);

        return $vehicle;
    }

    private function logIn(string $email, string $password = 'correct horse battery'): void
    {
        $crawler = $this->client->request('GET', '/vehicles/login');
        $form = $crawler->selectButton('Log in')->form();
        $form['email'] = $email;
        $form['password'] = $password;
        $this->client->submit($form);
    }

    private function stamp(): string
    {
        return self::getContainer()->get(SpamGuard::class)->stamp(time() - 10);
    }
}
