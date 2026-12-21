<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221103813 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Store each planet's Region in place of its jumps to Antares.";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planet ADD COLUMN region VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE planet DROP COLUMN jumps_to_ant');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE planet ADD COLUMN jumps_to_ant INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE planet DROP COLUMN region');
    }
}
