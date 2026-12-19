<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\AppUser;
use Psr\Cache\CacheItemPoolInterface;
use App\Import\FixtureImporter;
use App\Spec\RegistrySynchroniser;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * A kernel with an empty schema and the attribute registry loaded.
 *
 * The registry is not test data — it is the contract every specification value
 * references, and a database without it cannot store one. So it is built here
 * from the same definition the migration froze, rather than being stubbed.
 *
 * A browser comes with it, because the requirements that matter most on the
 * read side are about what a *page* does: the query landing in the URL, a
 * comparison refusing to put two measuring points in one row, a removed
 * vehicle answering 410.
 */
abstract class DatabaseTestCase extends WebTestCase
{

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $conn = $this->em->getConnection();
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $isMysql = $conn->getDatabasePlatform() instanceof AbstractMySQLPlatform;

        if ($isMysql) {
            $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        }
        try {
            $tool->dropSchema($metadata);
            $tool->createSchema($metadata);
        } finally {
            if ($isMysql) {
                $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        self::getContainer()->get(RegistrySynchroniser::class)->synchronise();

        // Every test starts with its full rate-limit budget. The pool is on
        // disk so a budget survives the kernel reboot between requests, which
        // means it also survives into the next test unless emptied here.
        /** @var CacheItemPoolInterface $pool */
        $pool = self::getContainer()->get('test.rate_limiter_pool');
        $pool->clear();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        parent::tearDown();
        self::ensureKernelShutdown();
    }

    /**
     * Both seed vehicles, and the stand-in the KTM fixture's PDF citation
     * needs. The fixture names a file rather than a digest, so the importer
     * hashes whatever is there — which is the behaviour the provenance
     * requirement asks for.
     */
    protected function importSeeds(): void
    {
        $sources = (string) self::getContainer()->getParameter('app.source_directory');

        if (!is_dir($sources)) {
            mkdir($sources, 0o777, true);
        }
        file_put_contents($sources.'/KTM-technical-specifications.pdf', "stand-in for the KTM spec sheet\n");

        $importer = self::getContainer()->get(FixtureImporter::class);
        $importer->importFile(\dirname(__DIR__, 2).'/fixtures/ktm-freeride-e-2027.yaml');
        $importer->importFile(\dirname(__DIR__, 2).'/fixtures/stark-varg-ex-2025.yaml');
        $this->em->clear();
    }

    /**
     * @param list<string> $roles beyond the ones AppUser derives for itself
     */
    protected function makeUser(
        string $email,
        string $name,
        bool $verified = true,
        array $roles = [],
        string $password = 'correct horse battery',
    ): AppUser {
        $user = (new AppUser())->setEmail($email)->setDisplayName($name)->setRoles($roles);

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, $password));

        if ($verified) {
            $user->completeVerification();
        }

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
