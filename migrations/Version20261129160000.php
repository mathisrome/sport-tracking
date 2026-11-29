<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reordering the exercises of a day (drag and drop) or removing one changes several positions in one
 * flush: the uniqueness of (day_id, position) is checked at commit (a constraint, DEFERRABLE INITIALLY
 * DEFERRED, in place of the unique index; the ORM mapping cannot express it, and still sees the index
 * behind it). Same as UNIQ_PROGRAM_DAY_POSITION.
 */
final class Version20261129160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Check the unique exercise position of a program day at commit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_PROGRAM_EXERCISE_POSITION');
        $this->addSql('ALTER TABLE program_exercise ADD CONSTRAINT UNIQ_PROGRAM_EXERCISE_POSITION UNIQUE (day_id, position) DEFERRABLE INITIALLY DEFERRED');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE program_exercise DROP CONSTRAINT UNIQ_PROGRAM_EXERCISE_POSITION');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_PROGRAM_EXERCISE_POSITION ON program_exercise (day_id, position)');
    }
}
