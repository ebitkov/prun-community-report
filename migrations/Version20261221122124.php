<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221122124 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the monthly Reports and their Figure records';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE report (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, month DATE NOT NULL, status VARCHAR(255) NOT NULL, closed_on DATE DEFAULT NULL, region VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C42F7784F62F1768EB61006 ON report (region, month)');
        $this->addSql('CREATE TABLE report_figure (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, value CLOB NOT NULL, computed_at DATETIME NOT NULL, as_of CLOB NOT NULL, flags CLOB NOT NULL, figure VARCHAR(64) NOT NULL, report_id INTEGER NOT NULL, FOREIGN KEY (report_id) REFERENCES report (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6A466E54BD2A4C02F57B37A ON report_figure (report_id, figure)');
        $this->addSql('CREATE INDEX IDX_6A466E54BD2A4C0 ON report_figure (report_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE report_figure');
        $this->addSql('DROP TABLE report');
    }
}
