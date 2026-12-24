<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261223083550 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rests between sets (#28): one running by session, its end kept by the server';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE rest_timer (id INT AUTO_INCREMENT NOT NULL, started_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, status VARCHAR(10) NOT NULL, session_id INT NOT NULL, running_session_id INT DEFAULT NULL, trigger_set_log_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_REST_TIMER_RUNNING_SESSION (running_session_id), INDEX IDX_6C100856613FECDF (session_id), INDEX IDX_6C1008565C05615B (trigger_set_log_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('ALTER TABLE rest_timer ADD CONSTRAINT FK_6C100856613FECDF FOREIGN KEY (session_id) REFERENCES workout_session (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rest_timer ADD CONSTRAINT FK_6C1008566E94BA88 FOREIGN KEY (running_session_id) REFERENCES workout_session (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE rest_timer ADD CONSTRAINT FK_6C1008565C05615B FOREIGN KEY (trigger_set_log_id) REFERENCES set_log (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE rest_timer DROP FOREIGN KEY FK_6C100856613FECDF');
        $this->addSql('ALTER TABLE rest_timer DROP FOREIGN KEY FK_6C1008566E94BA88');
        $this->addSql('ALTER TABLE rest_timer DROP FOREIGN KEY FK_6C1008565C05615B');
        $this->addSql('DROP TABLE rest_timer');
    }
}
