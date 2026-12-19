<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The queue between "an editor needs an attribute" and "the registry has one".
 *
 * `spec-model` / *Editing an unregistered attribute* requires a propose path
 * that is a moderator action rather than a silent insert. Without this table
 * the edit form was a dead end: an editor with a value the registry cannot
 * hold had nowhere to put it and no way to ask.
 */
final class Version20260827130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Attribute proposals, awaiting a moderator';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE attribute_proposal (
                id INT AUTO_INCREMENT NOT NULL,
                slug VARCHAR(64) NOT NULL,
                label VARCHAR(128) NOT NULL,
                group_slug VARCHAR(48) NOT NULL,
                data_type VARCHAR(16) NOT NULL,
                canonical_unit VARCHAR(16) NOT NULL,
                rationale LONGTEXT NOT NULL,
                example_value VARCHAR(255) DEFAULT NULL,
                status VARCHAR(16) DEFAULT 'pending' NOT NULL,
                created_at DATETIME NOT NULL,
                decided_at DATETIME DEFAULT NULL,
                decision_note LONGTEXT DEFAULT NULL,
                proposer_id INT DEFAULT NULL,
                vehicle_id INT DEFAULT NULL,
                decided_by_id INT DEFAULT NULL,
                INDEX IDX_proposal_proposer (proposer_id),
                INDEX IDX_proposal_vehicle (vehicle_id),
                INDEX IDX_proposal_decided_by (decided_by_id),
                INDEX idx_proposal_open (decided_at),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE attribute_proposal
                ADD CONSTRAINT FK_proposal_proposer FOREIGN KEY (proposer_id) REFERENCES app_user (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE attribute_proposal
                ADD CONSTRAINT FK_proposal_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE attribute_proposal
                ADD CONSTRAINT FK_proposal_decided_by FOREIGN KEY (decided_by_id) REFERENCES app_user (id) ON DELETE SET NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE attribute_proposal');
    }
}
