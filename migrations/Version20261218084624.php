<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261218084624 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__cogc_program AS
            SELECT
                id,
                type,
                started_at,
                ended_at,
                status
            FROM
                cogc_program
        SQL);
        $this->addSql('DROP TABLE cogc_program');
        $this->addSql(<<<'SQL'
            CREATE TABLE cogc_program (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                type VARCHAR(255) DEFAULT NULL,
                started_at DATETIME NOT NULL,
                ended_at DATETIME NOT NULL,
                status VARCHAR(255) NOT NULL
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO cogc_program (
                id, type, started_at, ended_at, status
            )
            SELECT
                id,
                type,
                started_at,
                ended_at,
                status
            FROM
                __temp__cogc_program
        SQL);
        $this->addSql('DROP TABLE __temp__cogc_program');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__infrastructure_report AS
            SELECT
                id,
                planet_id,
                simulation_period,
                started_at,
                is_explorers_grace_enabled
            FROM
                infrastructure_report
        SQL);
        $this->addSql('DROP TABLE infrastructure_report');
        $this->addSql(<<<'SQL'
            CREATE TABLE infrastructure_report (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                planet_id INTEGER NOT NULL,
                simulation_period INTEGER NOT NULL,
                started_at DATETIME NOT NULL,
                is_explorers_grace_enabled BOOLEAN NOT NULL,
                CONSTRAINT FK_517BB562A25E9820 FOREIGN KEY (planet_id) REFERENCES planet (id) ON
                UPDATE
                    NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO infrastructure_report (
                id, planet_id, simulation_period,
                started_at, is_explorers_grace_enabled
            )
            SELECT
                id,
                planet_id,
                simulation_period,
                started_at,
                is_explorers_grace_enabled
            FROM
                __temp__infrastructure_report
        SQL);
        $this->addSql('DROP TABLE __temp__infrastructure_report');
        $this->addSql('CREATE INDEX IDX_517BB562A25E9820 ON infrastructure_report (planet_id)');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__planet AS
            SELECT
                id,
                cogc_program_id,
                system_id,
                fio_id,
                natural_id,
                name,
                gravity,
                pressure,
                temperature,
                has_surface,
                fertility,
                planetary_infrastructure,
                jumps_to_ant
            FROM
                planet
        SQL);
        $this->addSql('DROP TABLE planet');
        $this->addSql(<<<'SQL'
            CREATE TABLE planet (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                cogc_program_id INTEGER DEFAULT NULL,
                system_id INTEGER NOT NULL,
                fio_id VARCHAR(255) NOT NULL,
                natural_id VARCHAR(255) NOT NULL,
                name VARCHAR(255) DEFAULT NULL,
                gravity DOUBLE PRECISION NOT NULL,
                pressure DOUBLE PRECISION NOT NULL,
                temperature DOUBLE PRECISION NOT NULL,
                has_surface BOOLEAN NOT NULL,
                fertility DOUBLE PRECISION NOT NULL,
                planetary_infrastructure CLOB DEFAULT NULL,
                jumps_to_ant INTEGER DEFAULT NULL,
                CONSTRAINT FK_68136AA544E133C2 FOREIGN KEY (cogc_program_id) REFERENCES cogc_program (id) ON
                UPDATE
                    NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE,
                    CONSTRAINT FK_68136AA5D0952FA5 FOREIGN KEY (system_id) REFERENCES system (id) ON
                UPDATE
                    NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO planet (
                id, cogc_program_id, system_id, fio_id,
                natural_id, name, gravity, pressure,
                temperature, has_surface, fertility,
                planetary_infrastructure, jumps_to_ant
            )
            SELECT
                id,
                cogc_program_id,
                system_id,
                fio_id,
                natural_id,
                name,
                gravity,
                pressure,
                temperature,
                has_surface,
                fertility,
                planetary_infrastructure,
                jumps_to_ant
            FROM
                __temp__planet
        SQL);
        $this->addSql('DROP TABLE __temp__planet');
        $this->addSql('CREATE INDEX IDX_68136AA5D0952FA5 ON planet (system_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA544E133C2 ON planet (cogc_program_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA5FBBE0F1A ON planet (natural_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA5108A3AF ON planet (fio_id)');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__messenger_messages AS
            SELECT
                id,
                body,
                headers,
                queue_name,
                created_at,
                available_at,
                delivered_at
            FROM
                messenger_messages
        SQL);
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                body CLOB NOT NULL,
                headers CLOB NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                available_at DATETIME NOT NULL,
                delivered_at DATETIME DEFAULT NULL
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO messenger_messages (
                id, body, headers, queue_name, created_at,
                available_at, delivered_at
            )
            SELECT
                id,
                body,
                headers,
                queue_name,
                created_at,
                available_at,
                delivered_at
            FROM
                __temp__messenger_messages
        SQL);
        $this->addSql('DROP TABLE __temp__messenger_messages');
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 ON messenger_messages (
                queue_name, available_at, delivered_at,
                id
            )
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__cogc_program AS
            SELECT
                id,
                type,
                started_at,
                ended_at,
                status
            FROM
                cogc_program
        SQL);
        $this->addSql('DROP TABLE cogc_program');
        $this->addSql(<<<'SQL'
            CREATE TABLE cogc_program (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                type VARCHAR(255) DEFAULT NULL,
                started_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
                ,
                ended_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
                ,
                status VARCHAR(255) NOT NULL
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO cogc_program (
                id, type, started_at, ended_at, status
            )
            SELECT
                id,
                type,
                started_at,
                ended_at,
                status
            FROM
                __temp__cogc_program
        SQL);
        $this->addSql('DROP TABLE __temp__cogc_program');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__infrastructure_report AS
            SELECT
                id,
                simulation_period,
                started_at,
                is_explorers_grace_enabled,
                planet_id
            FROM
                infrastructure_report
        SQL);
        $this->addSql('DROP TABLE infrastructure_report');
        $this->addSql(<<<'SQL'
            CREATE TABLE infrastructure_report (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                simulation_period INTEGER NOT NULL,
                started_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
                ,
                is_explorers_grace_enabled BOOLEAN NOT NULL,
                planet_id INTEGER NOT NULL,
                FOREIGN KEY (planet_id) REFERENCES planet (id) NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO infrastructure_report (
                id, simulation_period, started_at,
                is_explorers_grace_enabled, planet_id
            )
            SELECT
                id,
                simulation_period,
                started_at,
                is_explorers_grace_enabled,
                planet_id
            FROM
                __temp__infrastructure_report
        SQL);
        $this->addSql('DROP TABLE __temp__infrastructure_report');
        $this->addSql('CREATE INDEX IDX_517BB562A25E9820 ON infrastructure_report (planet_id)');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__messenger_messages AS
            SELECT
                id,
                body,
                headers,
                queue_name,
                created_at,
                available_at,
                delivered_at
            FROM
                messenger_messages
        SQL);
        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                body CLOB NOT NULL,
                headers CLOB NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
                ,
                available_at DATETIME NOT NULL --(DC2Type:datetime_immutable)
                ,
                delivered_at DATETIME DEFAULT NULL --(DC2Type:datetime_immutable)
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO messenger_messages (
                id, body, headers, queue_name, created_at,
                available_at, delivered_at
            )
            SELECT
                id,
                body,
                headers,
                queue_name,
                created_at,
                available_at,
                delivered_at
            FROM
                __temp__messenger_messages
        SQL);
        $this->addSql('DROP TABLE __temp__messenger_messages');
        $this->addSql('CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)');
        $this->addSql('CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)');
        $this->addSql(<<<'SQL'
            CREATE TEMPORARY TABLE __temp__planet AS
            SELECT
                id,
                fio_id,
                natural_id,
                name,
                gravity,
                pressure,
                temperature,
                has_surface,
                fertility,
                planetary_infrastructure,
                jumps_to_ant,
                cogc_program_id,
                system_id
            FROM
                planet
        SQL);
        $this->addSql('DROP TABLE planet');
        $this->addSql(<<<'SQL'
            CREATE TABLE planet (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                fio_id VARCHAR(255) NOT NULL,
                natural_id VARCHAR(255) NOT NULL,
                name VARCHAR(255) DEFAULT NULL,
                gravity DOUBLE PRECISION NOT NULL,
                pressure DOUBLE PRECISION NOT NULL,
                temperature DOUBLE PRECISION NOT NULL,
                has_surface BOOLEAN NOT NULL,
                fertility DOUBLE PRECISION NOT NULL,
                planetary_infrastructure CLOB DEFAULT NULL --(DC2Type:simple_array)
                ,
                jumps_to_ant INTEGER DEFAULT NULL,
                cogc_program_id INTEGER DEFAULT NULL,
                system_id INTEGER NOT NULL,
                FOREIGN KEY (cogc_program_id) REFERENCES cogc_program (id) NOT DEFERRABLE INITIALLY IMMEDIATE,
                FOREIGN KEY (system_id) REFERENCES system (id) NOT DEFERRABLE INITIALLY IMMEDIATE
            )
        SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO planet (
                id, fio_id, natural_id, name, gravity,
                pressure, temperature, has_surface,
                fertility, planetary_infrastructure,
                jumps_to_ant, cogc_program_id, system_id
            )
            SELECT
                id,
                fio_id,
                natural_id,
                name,
                gravity,
                pressure,
                temperature,
                has_surface,
                fertility,
                planetary_infrastructure,
                jumps_to_ant,
                cogc_program_id,
                system_id
            FROM
                __temp__planet
        SQL);
        $this->addSql('DROP TABLE __temp__planet');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA5108A3AF ON planet (fio_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA5FBBE0F1A ON planet (natural_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_68136AA544E133C2 ON planet (cogc_program_id)');
        $this->addSql('CREATE INDEX IDX_68136AA5D0952FA5 ON planet (system_id)');
    }
}
