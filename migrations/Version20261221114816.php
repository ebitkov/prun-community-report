<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221114816 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store Sites as Base intervals with the upload stamps they were dated by, in place of the old Site model.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE site');
        // The old Companies came with the old Sites; the Sites sync stores them again, one per FIO id.
        $this->addSql('DROP TABLE company');
        $this->addSql('CREATE TABLE company (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, fio_id VARCHAR(32) NOT NULL, name VARCHAR(255) NOT NULL, code VARCHAR(16) DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4FBF094F108A3AF ON company (fio_id)');
        $this->addSql('CREATE TABLE base_interval (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, last_seen_on DATE NOT NULL, closed_on DATE DEFAULT NULL, site_id VARCHAR(32) NOT NULL, ghost BOOLEAN NOT NULL, first_seen_on DATE NOT NULL, company_id INTEGER NOT NULL, planet_id INTEGER NOT NULL, CONSTRAINT FK_532D4C33979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_532D4C33A25E9820 FOREIGN KEY (planet_id) REFERENCES planet (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_532D4C333EF2958B ON base_interval (closed_on)');
        $this->addSql('CREATE INDEX IDX_532D4C33F6BD1646 ON base_interval (site_id)');
        $this->addSql('CREATE INDEX IDX_532D4C33979B1AD6 ON base_interval (company_id)');
        $this->addSql('CREATE INDEX IDX_532D4C33A25E9820 ON base_interval (planet_id)');
        $this->addSql('CREATE TABLE sites_upload (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, uploaded_at DATETIME NOT NULL, observed_on DATE NOT NULL, planet_id INTEGER NOT NULL, FOREIGN KEY (planet_id) REFERENCES planet (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_BBF3944EA25E9820B67B1E58 ON sites_upload (planet_id, uploaded_at)');
        $this->addSql('CREATE INDEX IDX_BBF3944EA25E9820 ON sites_upload (planet_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE site (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, planet_id INTEGER NOT NULL, owner_id INTEGER DEFAULT NULL, plot_id VARCHAR(255) NOT NULL COLLATE "BINARY", site_id VARCHAR(255) NOT NULL COLLATE "BINARY", plot_number INTEGER NOT NULL, CONSTRAINT FK_694309E4A25E9820 FOREIGN KEY (planet_id) REFERENCES planet (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_694309E47E3C61F9 FOREIGN KEY (owner_id) REFERENCES company (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_694309E47E3C61F9 ON site (owner_id)');
        $this->addSql('CREATE INDEX IDX_694309E4A25E9820 ON site (planet_id)');
        $this->addSql('DROP TABLE base_interval');
        $this->addSql('DROP TABLE sites_upload');
        $this->addSql('DROP TABLE company');
        $this->addSql('CREATE TABLE company (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, fio_id VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, code VARCHAR(5) NOT NULL)');
    }
}
