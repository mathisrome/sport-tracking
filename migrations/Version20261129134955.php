<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reordering or inserting days of a week changes several positions in one flush: the uniqueness of
 * (week_id, position) is checked at commit (a constraint, DEFERRABLE INITIALLY DEFERRED, in place of
 * the unique index; the ORM mapping cannot express it, and still sees the index behind it).
 */
final class Version20261129134955 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Check the unique day position of a program week at commit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_PROGRAM_DAY_POSITION');
        $this->addSql('ALTER TABLE program_day ADD CONSTRAINT UNIQ_PROGRAM_DAY_POSITION UNIQUE (week_id, position) DEFERRABLE INITIALLY DEFERRED');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE program_day DROP CONSTRAINT UNIQ_PROGRAM_DAY_POSITION');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PROGRAM_DAY_POSITION ON program_day (week_id, position)');
    }
}
