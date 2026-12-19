<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Align attribute_proposal foreign-key index names with Doctrine ORM metadata.
 */
final class Version20261219150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename attribute_proposal FK indexes to match Doctrine metadata';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_proposal_proposer TO IDX_23670E82B13FA634');
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_proposal_vehicle TO IDX_23670E82545317D1');
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_proposal_decided_by TO IDX_23670E82E26B496B');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_23670E82B13FA634 TO IDX_proposal_proposer');
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_23670E82545317D1 TO IDX_proposal_vehicle');
        $this->addSql('ALTER TABLE attribute_proposal RENAME INDEX IDX_23670E82E26B496B TO IDX_proposal_decided_by');
    }
}
