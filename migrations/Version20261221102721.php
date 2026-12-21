<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221102721 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the sync-run log and drop the Messenger queue table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE sync_run (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, status VARCHAR(255) NOT NULL, ran_at DATETIME NOT NULL, date DATE NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EE38DD73AA9E377A ON sync_run (date)');
        $this->addSql('CREATE TABLE sync_run_dataset (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(64) NOT NULL, status VARCHAR(255) NOT NULL, message CLOB DEFAULT NULL, sync_run_id INTEGER NOT NULL, FOREIGN KEY (sync_run_id) REFERENCES sync_run (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_54EEA8252C62101B5E237E06 ON sync_run_dataset (sync_run_id, name)');
        $this->addSql('CREATE INDEX IDX_54EEA8252C62101B ON sync_run_dataset (sync_run_id)');
        $this->addSql('DROP TABLE messenger_messages');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE messenger_messages (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, body CLOB NOT NULL COLLATE "BINARY", headers CLOB NOT NULL COLLATE "BINARY", queue_name VARCHAR(190) NOT NULL COLLATE "BINARY", created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (queue_name, available_at, delivered_at, id)');
        $this->addSql('DROP TABLE sync_run_dataset');
        $this->addSql('DROP TABLE sync_run');
    }
}
