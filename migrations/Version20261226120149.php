<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261226120149 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Timed exercises (#127): the prescription asks for a time, a set keeps it';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE program_exercise ADD prescription_timed TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE session_exercise ADD prescription_timed TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE set_log ADD duration_seconds SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE program_exercise DROP prescription_timed');
        $this->addSql('ALTER TABLE session_exercise DROP prescription_timed');
        $this->addSql('ALTER TABLE set_log DROP duration_seconds');
    }
}
