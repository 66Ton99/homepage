<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The wiki's schema.
 *
 * Shapes worth knowing before reading the DDL, all argued in design.md:
 *
 * - `vehicle_spec_value` stores every number twice — `value_canonical` in the
 *   attribute's canonical unit and `value_original` + `unit_original` exactly
 *   as the source printed it. Conversion happens on write, never on read.
 * - `is_unknown` is a column rather than a magic value, because a source's
 *   placeholder must never be storable as a number.
 * - `variant_key` is redundant with `variant_id` and exists so the unique key
 *   below constrains shared values too: MySQL counts every NULL in a unique
 *   index as distinct.
 * - `revision.snapshot` is a complete JSON copy of the vehicle at that edit.
 *   Diffs are computed between snapshots at render time; rollback writes an
 *   old snapshot forward as a new revision.
 */
final class Version20260826090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vehicles wiki: catalogue, attribute registry, values, revisions and accounts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(64) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, verified_at DATETIME DEFAULT NULL, blocked_at DATETIME DEFAULT NULL, blocked_reason VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), UNIQUE INDEX uniq_user_display_name (display_name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE make (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(128) NOT NULL, country VARCHAR(2) DEFAULT NULL, UNIQUE INDEX uniq_make_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE report (id INT AUTO_INCREMENT NOT NULL, reason LONGTEXT NOT NULL, created_at DATETIME NOT NULL, resolved_at DATETIME DEFAULT NULL, revision_id INT NOT NULL, reporter_id INT DEFAULT NULL, resolved_by_id INT DEFAULT NULL, INDEX IDX_C42F77841DFA7C8F (revision_id), INDEX IDX_C42F7784E1CFE6F5 (reporter_id), INDEX IDX_C42F77846713A32B (resolved_by_id), INDEX idx_report_open (resolved_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE revision (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, summary VARCHAR(255) NOT NULL, snapshot JSON NOT NULL, is_rollback TINYINT NOT NULL, ip_hash VARCHAR(64) DEFAULT NULL, vehicle_id INT NOT NULL, author_id INT DEFAULT NULL, parent_id INT DEFAULT NULL, restored_revision_id INT DEFAULT NULL, INDEX IDX_6D6315CC545317D1 (vehicle_id), INDEX IDX_6D6315CCF675F31B (author_id), INDEX IDX_6D6315CC727ACA70 (parent_id), INDEX IDX_6D6315CC8C5AD93B (restored_revision_id), INDEX idx_revision_vehicle_created (vehicle_id, created_at), INDEX idx_revision_author (author_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE source (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(16) NOT NULL, title VARCHAR(255) NOT NULL, publisher VARCHAR(128) NOT NULL, url VARCHAR(1024) DEFAULT NULL, file_sha256 VARCHAR(64) DEFAULT NULL, retrieved_at DATE NOT NULL, note LONGTEXT DEFAULT NULL, INDEX idx_source_sha (file_sha256), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE spec_attribute (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, data_type VARCHAR(16) NOT NULL, canonical_unit VARCHAR(16) NOT NULL, metric_unit VARCHAR(16) DEFAULT NULL, imperial_unit VARCHAR(16) DEFAULT NULL, convention VARCHAR(32) NOT NULL, ord INT NOT NULL, comparable TINYINT NOT NULL, filterable TINYINT NOT NULL, min_canonical DOUBLE PRECISION DEFAULT NULL, max_canonical DOUBLE PRECISION DEFAULT NULL, group_id INT NOT NULL, INDEX IDX_D0EA5E6CFE54D947 (group_id), UNIQUE INDEX uniq_spec_attribute_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE spec_attribute_translation (id INT AUTO_INCREMENT NOT NULL, locale VARCHAR(5) NOT NULL, label VARCHAR(128) NOT NULL, unit_label VARCHAR(32) DEFAULT NULL, description LONGTEXT DEFAULT NULL, attribute_id INT NOT NULL, INDEX IDX_D983FCBBB6E62EFA (attribute_id), UNIQUE INDEX uniq_attribute_locale (attribute_id, locale), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE spec_group (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(48) NOT NULL, ord INT NOT NULL, UNIQUE INDEX uniq_spec_group_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(96) NOT NULL, name VARCHAR(128) NOT NULL, model_year INT DEFAULT NULL, category VARCHAR(32) NOT NULL, propulsion VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, make_id INT NOT NULL, current_revision_id INT DEFAULT NULL, INDEX IDX_1B80E486CFBF73EB (make_id), INDEX IDX_1B80E486A32ED756 (current_revision_id), INDEX idx_vehicle_status (status), INDEX idx_vehicle_category (category), INDEX idx_vehicle_propulsion (propulsion), UNIQUE INDEX uniq_vehicle_make_slug (make_id, slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_image (id INT AUTO_INCREMENT NOT NULL, path VARCHAR(255) NOT NULL, license VARCHAR(64) NOT NULL, author VARCHAR(128) NOT NULL, source_url VARCHAR(1024) NOT NULL, permission_ref VARCHAR(255) DEFAULT NULL, caption VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, vehicle_id INT NOT NULL, INDEX IDX_A79284B3545317D1 (vehicle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_slug_alias (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(96) NOT NULL, created_at DATETIME NOT NULL, make_id INT NOT NULL, vehicle_id INT NOT NULL, INDEX IDX_B10660F4CFBF73EB (make_id), INDEX IDX_B10660F4545317D1 (vehicle_id), UNIQUE INDEX uniq_alias_make_slug (make_id, slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_spec_value (id INT AUTO_INCREMENT NOT NULL, variant_key VARCHAR(64) DEFAULT '-' NOT NULL, value_canonical DOUBLE PRECISION DEFAULT NULL, value_min DOUBLE PRECISION DEFAULT NULL, value_max DOUBLE PRECISION DEFAULT NULL, value_text LONGTEXT DEFAULT NULL, value_bool TINYINT DEFAULT NULL, ratio_numerator INT DEFAULT NULL, ratio_denominator INT DEFAULT NULL, value_original VARCHAR(255) NOT NULL, unit_original VARCHAR(32) DEFAULT NULL, convention VARCHAR(32) DEFAULT 'none' NOT NULL, is_unknown TINYINT NOT NULL, note LONGTEXT DEFAULT NULL, vehicle_id INT NOT NULL, variant_id INT DEFAULT NULL, attribute_id INT NOT NULL, source_id INT DEFAULT NULL, introduced_in_revision_id INT DEFAULT NULL, INDEX IDX_8F1DF709545317D1 (vehicle_id), INDEX IDX_8F1DF7093B69A9AF (variant_id), INDEX IDX_8F1DF709953C1C61 (source_id), INDEX IDX_8F1DF70949FB84C9 (introduced_in_revision_id), INDEX idx_value_attribute (attribute_id), INDEX idx_value_unknown (is_unknown), INDEX idx_value_canonical (attribute_id, value_canonical), UNIQUE INDEX uniq_value_vehicle_variant_attribute_convention (vehicle_id, variant_key, attribute_id, convention), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_translation (id INT AUTO_INCREMENT NOT NULL, locale VARCHAR(5) NOT NULL, intro LONGTEXT DEFAULT NULL, body LONGTEXT DEFAULT NULL, vehicle_id INT NOT NULL, translated_from_revision_id INT DEFAULT NULL, INDEX IDX_3A523819545317D1 (vehicle_id), INDEX IDX_3A5238192B09B3AB (translated_from_revision_id), UNIQUE INDEX uniq_vehicle_locale (vehicle_id, locale), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE vehicle_variant (id INT AUTO_INCREMENT NOT NULL, slug VARCHAR(64) NOT NULL, name VARCHAR(96) NOT NULL, ord INT NOT NULL, vehicle_id INT NOT NULL, INDEX IDX_EE30E2C2545317D1 (vehicle_id), UNIQUE INDEX uniq_variant_vehicle_slug (vehicle_id, slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE report ADD CONSTRAINT FK_C42F77841DFA7C8F FOREIGN KEY (revision_id) REFERENCES revision (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE report ADD CONSTRAINT FK_C42F77846713A32B FOREIGN KEY (resolved_by_id) REFERENCES app_user (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE report ADD CONSTRAINT FK_C42F7784E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES app_user (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE revision ADD CONSTRAINT FK_6D6315CC545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE revision ADD CONSTRAINT FK_6D6315CC727ACA70 FOREIGN KEY (parent_id) REFERENCES revision (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE revision ADD CONSTRAINT FK_6D6315CC8C5AD93B FOREIGN KEY (restored_revision_id) REFERENCES revision (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE revision ADD CONSTRAINT FK_6D6315CCF675F31B FOREIGN KEY (author_id) REFERENCES app_user (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE spec_attribute ADD CONSTRAINT FK_D0EA5E6CFE54D947 FOREIGN KEY (group_id) REFERENCES spec_group (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE spec_attribute_translation ADD CONSTRAINT FK_D983FCBBB6E62EFA FOREIGN KEY (attribute_id) REFERENCES spec_attribute (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle ADD CONSTRAINT FK_1B80E486A32ED756 FOREIGN KEY (current_revision_id) REFERENCES revision (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle ADD CONSTRAINT FK_1B80E486CFBF73EB FOREIGN KEY (make_id) REFERENCES make (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_image ADD CONSTRAINT FK_A79284B3545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_slug_alias ADD CONSTRAINT FK_B10660F4545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_slug_alias ADD CONSTRAINT FK_B10660F4CFBF73EB FOREIGN KEY (make_id) REFERENCES make (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_spec_value ADD CONSTRAINT FK_8F1DF7093B69A9AF FOREIGN KEY (variant_id) REFERENCES vehicle_variant (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_spec_value ADD CONSTRAINT FK_8F1DF70949FB84C9 FOREIGN KEY (introduced_in_revision_id) REFERENCES revision (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_spec_value ADD CONSTRAINT FK_8F1DF709545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_spec_value ADD CONSTRAINT FK_8F1DF709953C1C61 FOREIGN KEY (source_id) REFERENCES source (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_spec_value ADD CONSTRAINT FK_8F1DF709B6E62EFA FOREIGN KEY (attribute_id) REFERENCES spec_attribute (id)
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_translation ADD CONSTRAINT FK_3A5238192B09B3AB FOREIGN KEY (translated_from_revision_id) REFERENCES revision (id) ON DELETE SET NULL
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_translation ADD CONSTRAINT FK_3A523819545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE vehicle_variant ADD CONSTRAINT FK_EE30E2C2545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id) ON DELETE CASCADE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('SET FOREIGN_KEY_CHECKS = 0');
        $this->addSql('DROP TABLE IF EXISTS app_user');
        $this->addSql('DROP TABLE IF EXISTS make');
        $this->addSql('DROP TABLE IF EXISTS report');
        $this->addSql('DROP TABLE IF EXISTS revision');
        $this->addSql('DROP TABLE IF EXISTS source');
        $this->addSql('DROP TABLE IF EXISTS spec_attribute');
        $this->addSql('DROP TABLE IF EXISTS spec_attribute_translation');
        $this->addSql('DROP TABLE IF EXISTS spec_group');
        $this->addSql('DROP TABLE IF EXISTS vehicle');
        $this->addSql('DROP TABLE IF EXISTS vehicle_image');
        $this->addSql('DROP TABLE IF EXISTS vehicle_slug_alias');
        $this->addSql('DROP TABLE IF EXISTS vehicle_spec_value');
        $this->addSql('DROP TABLE IF EXISTS vehicle_translation');
        $this->addSql('DROP TABLE IF EXISTS vehicle_variant');
        $this->addSql('SET FOREIGN_KEY_CHECKS = 1');
    }
}
