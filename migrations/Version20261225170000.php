<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Encrypting health data, step 1 of 3. The columns change name: the version of the app still running can no longer
 * write to them, so nothing is lost between the copy (step 2) and the removal (step 3).
 */
final class Version20261225170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Health data, 1/3: set the columns in clear aside, add the encrypted ones';
    }

    /** MariaDB commits each DDL statement by itself: no transaction. IF (NOT) EXISTS: it can run again after an interruption. */
    public function isTransactional(): bool
    {
        return false;
    }

    /** A missing or unusable key stops here, before anything changes. */
    public function preUp(Schema $schema): void
    {
        $this->connection->convertToDatabaseValue('', 'encrypted_text');
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wellness_check_in CHANGE COLUMN IF EXISTS mood mood_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS mood_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS sleep sleep_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS sleep_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS energy energy_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS energy_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS soreness_upper soreness_upper_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS soreness_upper_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS soreness_lower soreness_lower_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS soreness_lower_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS nutrition nutrition_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS nutrition_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS stress stress_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS stress_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS motivation motivation_plain SMALLINT DEFAULT NULL, ADD COLUMN IF NOT EXISTS motivation_encrypted LONGTEXT DEFAULT NULL, CHANGE COLUMN IF EXISTS note note_plain LONGTEXT DEFAULT NULL, ADD COLUMN IF NOT EXISTS note_encrypted LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE workout_session CHANGE COLUMN IF EXISTS athlete_note athlete_note_plain LONGTEXT DEFAULT NULL, ADD COLUMN IF NOT EXISTS athlete_note_encrypted LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE session_exercise CHANGE COLUMN IF EXISTS athlete_note athlete_note_plain LONGTEXT DEFAULT NULL, ADD COLUMN IF NOT EXISTS athlete_note_encrypted LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE wellness_check_in CHANGE COLUMN IF EXISTS mood_plain mood SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS mood_encrypted, CHANGE COLUMN IF EXISTS sleep_plain sleep SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS sleep_encrypted, CHANGE COLUMN IF EXISTS energy_plain energy SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS energy_encrypted, CHANGE COLUMN IF EXISTS soreness_upper_plain soreness_upper SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS soreness_upper_encrypted, CHANGE COLUMN IF EXISTS soreness_lower_plain soreness_lower SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS soreness_lower_encrypted, CHANGE COLUMN IF EXISTS nutrition_plain nutrition SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS nutrition_encrypted, CHANGE COLUMN IF EXISTS stress_plain stress SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS stress_encrypted, CHANGE COLUMN IF EXISTS motivation_plain motivation SMALLINT DEFAULT NULL, DROP COLUMN IF EXISTS motivation_encrypted, CHANGE COLUMN IF EXISTS note_plain note LONGTEXT DEFAULT NULL, DROP COLUMN IF EXISTS note_encrypted');
        $this->addSql('ALTER TABLE workout_session CHANGE COLUMN IF EXISTS athlete_note_plain athlete_note LONGTEXT DEFAULT NULL, DROP COLUMN IF EXISTS athlete_note_encrypted');
        $this->addSql('ALTER TABLE session_exercise CHANGE COLUMN IF EXISTS athlete_note_plain athlete_note LONGTEXT DEFAULT NULL, DROP COLUMN IF EXISTS athlete_note_encrypted');
    }
}
