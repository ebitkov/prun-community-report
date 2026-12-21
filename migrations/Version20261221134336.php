<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221134336 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the raw COGC series of program periods';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE cogc_period (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, program VARCHAR(64) NOT NULL, planet_id INTEGER NOT NULL, FOREIGN KEY (planet_id) REFERENCES planet (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_45DC732E55A0507C ON cogc_period (starts_at)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_45DC732EA25E982055A0507C ON cogc_period (planet_id, starts_at)');
        $this->addSql('CREATE INDEX IDX_45DC732EA25E9820 ON cogc_period (planet_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE cogc_period');
    }
}
