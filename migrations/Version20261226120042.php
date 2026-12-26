<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226120042 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mandatory RPE: the choice of the coach, for each athlete, and the one of the athlete';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE coach_athlete ADD rpe_required TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE user ADD rpe_required TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE coach_athlete DROP rpe_required');
        $this->addSql('ALTER TABLE `user` DROP rpe_required');
    }
}
