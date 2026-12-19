<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The single-use verification link.
 *
 * A separate migration rather than an edit to the one that created `app_user`:
 * accounts genuinely arrived after the catalogue did, and a migration that has
 * been generated is history whether or not it has run anywhere yet.
 *
 * The token is stored hashed, for the same reason a password is — a database
 * dump should not hand somebody a working link into an account.
 */
final class Version20260826090200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Account e-mail verification: a hashed, expiring, single-use token';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user
                ADD verification_token_hash VARCHAR(64) DEFAULT NULL,
                ADD verification_expires_at DATETIME DEFAULT NULL,
                ADD verification_sent_at DATETIME DEFAULT NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE app_user
                DROP verification_token_hash,
                DROP verification_expires_at,
                DROP verification_sent_at
            SQL);
    }
}
