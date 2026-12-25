<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Encrypting health data, step 3 of 3: step 2 has read back every encrypted value and compared it.
 */
final class Version20261225170200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Health data, 3/3: drop the columns in clear';
    }

    /** MariaDB commits each DDL statement by itself: no transaction. IF (NOT) EXISTS: it can run again after an interruption. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wellness_check_in DROP COLUMN IF EXISTS mood_plain, DROP COLUMN IF EXISTS sleep_plain, DROP COLUMN IF EXISTS energy_plain, DROP COLUMN IF EXISTS soreness_upper_plain, DROP COLUMN IF EXISTS soreness_lower_plain, DROP COLUMN IF EXISTS nutrition_plain, DROP COLUMN IF EXISTS stress_plain, DROP COLUMN IF EXISTS motivation_plain, DROP COLUMN IF EXISTS note_plain');
        $this->addSql('ALTER TABLE workout_session DROP COLUMN IF EXISTS athlete_note_plain');
        $this->addSql('ALTER TABLE session_exercise DROP COLUMN IF EXISTS athlete_note_plain');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wellness_check_in ADD COLUMN IF NOT EXISTS mood_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS sleep_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS energy_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS soreness_upper_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS soreness_lower_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS nutrition_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS stress_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS motivation_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS note_plain LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE workout_session ADD COLUMN IF NOT EXISTS athlete_note_plain LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE session_exercise ADD COLUMN IF NOT EXISTS athlete_note_plain LONGTEXT DEFAULT NULL');
    }
}
