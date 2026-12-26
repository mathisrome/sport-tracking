<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * workout_session.coach_comment becomes encrypted_text without any SQL: the column type is the same, and no version of the
 * app had written to it yet.
 */
final class Version20261226120056 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'When a coach commented a session (#39)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workout_session ADD coach_commented_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workout_session DROP coach_commented_at');
    }
}
