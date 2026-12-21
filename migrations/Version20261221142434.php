<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221142434 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the raw POPR series of population reports, replacing the per-planet infrastructure reports';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE population_report (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, reported_at DATETIME NOT NULL, explorers_grace BOOLEAN NOT NULL, population CLOB NOT NULL, population_difference CLOB NOT NULL, average_happiness CLOB NOT NULL, unemployment_rate CLOB NOT NULL, open_jobs CLOB NOT NULL, need_fulfillment CLOB NOT NULL, simulation_period INTEGER NOT NULL, planet_id INTEGER NOT NULL, FOREIGN KEY (planet_id) REFERENCES planet (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_D01C2C7B41D374DA ON population_report (reported_at)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D01C2C7BA25E982069EC9A12 ON population_report (planet_id, simulation_period)');
        $this->addSql('CREATE INDEX IDX_D01C2C7BA25E9820 ON population_report (planet_id)');
        // The tables that refer to infrastructure_report go first.
        $this->addSql('DROP TABLE infrastructure');
        $this->addSql('DROP TABLE population');
        $this->addSql('DROP TABLE infrastructure_report');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE infrastructure (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, report_id INTEGER NOT NULL, type VARCHAR(255) NOT NULL COLLATE "BINARY", ticker VARCHAR(255) NOT NULL COLLATE "BINARY", name VARCHAR(255) NOT NULL COLLATE "BINARY", level INTEGER NOT NULL, active_level INTEGER NOT NULL, current_level INTEGER NOT NULL, CONSTRAINT FK_D129B1904BD2A4C0 FOREIGN KEY (report_id) REFERENCES infrastructure_report (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_D129B1904BD2A4C0 ON infrastructure (report_id)');
        $this->addSql('CREATE TABLE infrastructure_report (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, planet_id INTEGER NOT NULL, simulation_period INTEGER NOT NULL, started_at DATETIME NOT NULL, is_explorers_grace_enabled BOOLEAN NOT NULL, CONSTRAINT FK_517BB562A25E9820 FOREIGN KEY (planet_id) REFERENCES planet (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_517BB562A25E9820 ON infrastructure_report (planet_id)');
        $this->addSql('CREATE TABLE population (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, report_id INTEGER NOT NULL, type VARCHAR(255) NOT NULL COLLATE "BINARY", amount INTEGER NOT NULL, difference INTEGER NOT NULL, average_happiness DOUBLE PRECISION NOT NULL, unemployment_rate DOUBLE PRECISION NOT NULL, open_jobs INTEGER NOT NULL, CONSTRAINT FK_B449A0084BD2A4C0 FOREIGN KEY (report_id) REFERENCES infrastructure_report (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_B449A0084BD2A4C0 ON population (report_id)');
        $this->addSql('DROP TABLE population_report');
    }
}
