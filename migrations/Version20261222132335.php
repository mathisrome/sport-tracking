<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261222132335 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Wellness check-in of a session (#35): 8 optional ratings and a note, 0 or 1 by session';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE wellness_check_in (id INT AUTO_INCREMENT NOT NULL, mood SMALLINT DEFAULT NULL, sleep SMALLINT DEFAULT NULL, energy SMALLINT DEFAULT NULL, soreness_upper SMALLINT DEFAULT NULL, soreness_lower SMALLINT DEFAULT NULL, nutrition SMALLINT DEFAULT NULL, stress SMALLINT DEFAULT NULL, motivation SMALLINT DEFAULT NULL, note LONGTEXT DEFAULT NULL, session_id INT NOT NULL, UNIQUE INDEX UNIQ_9E71BBF613FECDF (session_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('ALTER TABLE wellness_check_in ADD CONSTRAINT FK_9E71BBF613FECDF FOREIGN KEY (session_id) REFERENCES workout_session (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE wellness_check_in DROP FOREIGN KEY FK_9E71BBF613FECDF');
        $this->addSql('DROP TABLE wellness_check_in');
    }
}
