<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sign-in with Google.
 *
 * `google_id` is Google's `sub` claim, not the address. Matching on the
 * address alone would hand an account to whoever is issued that address next;
 * `sub` is the identifier Google promises never to reuse. Nullable, because
 * most accounts will never have one — and unique, because two accounts sharing
 * one would mean two people signing in as each other.
 */
final class Version20260827120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link an account to a Google identity';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user ADD google_id VARCHAR(64) DEFAULT NULL
            SQL);

        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_user_google_id ON app_user (google_id)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DROP INDEX uniq_user_google_id ON app_user
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE app_user DROP google_id
            SQL);
    }
}
