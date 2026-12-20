<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261220111556 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schema on MariaDB (replaces the PostgreSQL migrations): tables, foreign keys and the CHECK constraints the ORM mapping cannot express';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE coach_athlete (id INT AUTO_INCREMENT NOT NULL, invited_email VARCHAR(180) NOT NULL, token VARCHAR(64) NOT NULL, status VARCHAR(10) NOT NULL, invited_at DATETIME NOT NULL, accepted_at DATETIME DEFAULT NULL, ended_at DATETIME DEFAULT NULL, coach_id INT NOT NULL, athlete_id INT DEFAULT NULL, active_athlete_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_COACH_ATHLETE_ACTIVE_ATHLETE (active_athlete_id), UNIQUE INDEX UNIQ_COACH_ATHLETE_TOKEN (token), INDEX IDX_7BEB6B693C105691 (coach_id), INDEX IDX_7BEB6B69FE6BCB8B (athlete_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE exercise (id INT AUTO_INCREMENT NOT NULL, name_fr VARCHAR(100) DEFAULT NULL, name_en VARCHAR(100) DEFAULT NULL, global_name_fr VARCHAR(100) DEFAULT NULL, global_name_en VARCHAR(100) DEFAULT NULL, primary_muscle VARCHAR(20) NOT NULL, secondary_muscles JSON NOT NULL, youtube_url VARCHAR(255) DEFAULT NULL, instructions_fr LONGTEXT DEFAULT NULL, instructions_en LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, owner_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_EXERCISE_OWNER_NAME_FR (owner_id, name_fr), UNIQUE INDEX UNIQ_EXERCISE_OWNER_NAME_EN (owner_id, name_en), UNIQUE INDEX UNIQ_EXERCISE_GLOBAL_NAME_FR (global_name_fr), UNIQUE INDEX UNIQ_EXERCISE_GLOBAL_NAME_EN (global_name_en), INDEX IDX_AEDAD51C7E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE program (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, goal LONGTEXT DEFAULT NULL, status VARCHAR(10) NOT NULL, start_date DATE NOT NULL, planned_weeks SMALLINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, athlete_id INT NOT NULL, active_athlete_id INT DEFAULT NULL, author_id INT NOT NULL, UNIQUE INDEX UNIQ_PROGRAM_ACTIVE_ATHLETE (active_athlete_id), INDEX IDX_92ED7784FE6BCB8B (athlete_id), INDEX IDX_92ED7784F675F31B (author_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE program_day (id INT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, name VARCHAR(100) NOT NULL, suggested_weekday SMALLINT DEFAULT NULL, week_id INT NOT NULL, INDEX IDX_PROGRAM_DAY_POSITION (week_id, position), INDEX IDX_6E9F101AC86F3B2F (week_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE program_exercise (id INT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, prescription_target_muscle VARCHAR(20) NOT NULL, prescription_technique VARCHAR(20) NOT NULL, prescription_group_key INT DEFAULT NULL, prescription_warmup VARCHAR(30) DEFAULT NULL, prescription_sets SMALLINT NOT NULL, prescription_reps_min SMALLINT DEFAULT NULL, prescription_reps_max SMALLINT DEFAULT NULL, prescription_amrap TINYINT NOT NULL, prescription_tempo VARCHAR(20) DEFAULT NULL, prescription_rest_seconds SMALLINT NOT NULL, prescription_percent_rm SMALLINT DEFAULT NULL, prescription_target_rpe NUMERIC(3, 1) DEFAULT NULL, prescription_coach_notes LONGTEXT DEFAULT NULL, day_id INT NOT NULL, exercise_id INT NOT NULL, INDEX IDX_PROGRAM_EXERCISE_POSITION (day_id, position), INDEX IDX_2FEF29299C24126 (day_id), INDEX IDX_2FEF2929E934951A (exercise_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE program_week (id INT AUTO_INCREMENT NOT NULL, number SMALLINT NOT NULL, published_at DATETIME DEFAULT NULL, program_id INT NOT NULL, duplicated_from_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_PROGRAM_WEEK_NUMBER (program_id, number), INDEX IDX_56BC3CC73EB8070A (program_id), INDEX IDX_56BC3CC7F0949296 (duplicated_from_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE session_exercise (id INT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, athlete_note LONGTEXT DEFAULT NULL, skipped TINYINT NOT NULL, prescription_target_muscle VARCHAR(20) NOT NULL, prescription_technique VARCHAR(20) NOT NULL, prescription_group_key INT DEFAULT NULL, prescription_warmup VARCHAR(30) DEFAULT NULL, prescription_sets SMALLINT NOT NULL, prescription_reps_min SMALLINT DEFAULT NULL, prescription_reps_max SMALLINT DEFAULT NULL, prescription_amrap TINYINT NOT NULL, prescription_tempo VARCHAR(20) DEFAULT NULL, prescription_rest_seconds SMALLINT NOT NULL, prescription_percent_rm SMALLINT DEFAULT NULL, prescription_target_rpe NUMERIC(3, 1) DEFAULT NULL, prescription_coach_notes LONGTEXT DEFAULT NULL, session_id INT NOT NULL, exercise_id INT NOT NULL, source_program_exercise_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_SESSION_EXERCISE_POSITION (session_id, position), INDEX IDX_2576B574613FECDF (session_id), INDEX IDX_2576B574E934951A (exercise_id), INDEX IDX_2576B57432133CDA (source_program_exercise_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE set_log (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(10) NOT NULL, set_number SMALLINT NOT NULL, reps SMALLINT DEFAULT NULL, `load` NUMERIC(7, 3) DEFAULT NULL, load_unit VARCHAR(2) DEFAULT NULL, load_label VARCHAR(50) DEFAULT NULL, rpe NUMERIC(3, 1) DEFAULT NULL, logged_at DATETIME NOT NULL, session_exercise_id INT NOT NULL, UNIQUE INDEX UNIQ_SET_LOG_NUMBER (session_exercise_id, type, set_number), INDEX IDX_F797630D156D8B6D (session_exercise_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, locale VARCHAR(2) DEFAULT NULL, weight_unit VARCHAR(2) DEFAULT \'kg\' NOT NULL, first_name VARCHAR(100) DEFAULT NULL, last_name VARCHAR(100) DEFAULT NULL, avatar_path VARCHAR(255) DEFAULT NULL, auto_start_rest TINYINT DEFAULT 0 NOT NULL, notification_prefs JSON DEFAULT \'{}\' NOT NULL, active TINYINT DEFAULT 1 NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE workout_session (id INT AUTO_INCREMENT NOT NULL, program_week_number SMALLINT NOT NULL, status VARCHAR(12) NOT NULL, started_at DATETIME NOT NULL, finished_at DATETIME DEFAULT NULL, session_rpe SMALLINT DEFAULT NULL, duration_minutes SMALLINT DEFAULT NULL, athlete_note LONGTEXT DEFAULT NULL, coach_comment LONGTEXT DEFAULT NULL, current_block SMALLINT DEFAULT 1 NOT NULL, program_day_id INT NOT NULL, INDEX IDX_WORKOUT_SESSION_DAY_STATUS (program_day_id, status, finished_at), INDEX IDX_AC82B97C5D827F7C (program_day_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE coach_athlete ADD CONSTRAINT CHK_COACH_ATHLETE_NOT_SELF CHECK (coach_id <> athlete_id)');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT CHK_EXERCISE_NAME CHECK (name_fr IS NOT NULL OR name_en IS NOT NULL)');
        $this->addSql('ALTER TABLE program_day ADD CONSTRAINT CHK_PROGRAM_DAY_POSITION CHECK (position BETWEEN 1 AND 7)');
        $this->addSql('ALTER TABLE set_log ADD CONSTRAINT CHK_SET_LOG_LOAD_UNIT CHECK ((`load` IS NULL) = (load_unit IS NULL))');
        $this->addSql('ALTER TABLE coach_athlete ADD CONSTRAINT FK_7BEB6B693C105691 FOREIGN KEY (coach_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coach_athlete ADD CONSTRAINT FK_7BEB6B69FE6BCB8B FOREIGN KEY (athlete_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coach_athlete ADD CONSTRAINT FK_7BEB6B69DFC9A97D FOREIGN KEY (active_athlete_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_AEDAD51C7E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program ADD CONSTRAINT FK_92ED7784FE6BCB8B FOREIGN KEY (athlete_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program ADD CONSTRAINT FK_92ED7784DFC9A97D FOREIGN KEY (active_athlete_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program ADD CONSTRAINT FK_92ED7784F675F31B FOREIGN KEY (author_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program_day ADD CONSTRAINT FK_6E9F101AC86F3B2F FOREIGN KEY (week_id) REFERENCES program_week (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program_exercise ADD CONSTRAINT FK_2FEF29299C24126 FOREIGN KEY (day_id) REFERENCES program_day (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program_exercise ADD CONSTRAINT FK_2FEF2929E934951A FOREIGN KEY (exercise_id) REFERENCES exercise (id) ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE program_week ADD CONSTRAINT FK_56BC3CC73EB8070A FOREIGN KEY (program_id) REFERENCES program (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE program_week ADD CONSTRAINT FK_56BC3CC7F0949296 FOREIGN KEY (duplicated_from_id) REFERENCES program_week (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE session_exercise ADD CONSTRAINT FK_2576B574613FECDF FOREIGN KEY (session_id) REFERENCES workout_session (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE session_exercise ADD CONSTRAINT FK_2576B574E934951A FOREIGN KEY (exercise_id) REFERENCES exercise (id) ON DELETE NO ACTION');
        $this->addSql('ALTER TABLE session_exercise ADD CONSTRAINT FK_2576B57432133CDA FOREIGN KEY (source_program_exercise_id) REFERENCES program_exercise (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE set_log ADD CONSTRAINT FK_F797630D156D8B6D FOREIGN KEY (session_exercise_id) REFERENCES session_exercise (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE workout_session ADD CONSTRAINT FK_AC82B97C5D827F7C FOREIGN KEY (program_day_id) REFERENCES program_day (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE coach_athlete DROP FOREIGN KEY FK_7BEB6B693C105691');
        $this->addSql('ALTER TABLE coach_athlete DROP FOREIGN KEY FK_7BEB6B69FE6BCB8B');
        $this->addSql('ALTER TABLE coach_athlete DROP FOREIGN KEY FK_7BEB6B69DFC9A97D');
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_AEDAD51C7E3C61F9');
        $this->addSql('ALTER TABLE program DROP FOREIGN KEY FK_92ED7784FE6BCB8B');
        $this->addSql('ALTER TABLE program DROP FOREIGN KEY FK_92ED7784DFC9A97D');
        $this->addSql('ALTER TABLE program DROP FOREIGN KEY FK_92ED7784F675F31B');
        $this->addSql('ALTER TABLE program_day DROP FOREIGN KEY FK_6E9F101AC86F3B2F');
        $this->addSql('ALTER TABLE program_exercise DROP FOREIGN KEY FK_2FEF29299C24126');
        $this->addSql('ALTER TABLE program_exercise DROP FOREIGN KEY FK_2FEF2929E934951A');
        $this->addSql('ALTER TABLE program_week DROP FOREIGN KEY FK_56BC3CC73EB8070A');
        $this->addSql('ALTER TABLE program_week DROP FOREIGN KEY FK_56BC3CC7F0949296');
        $this->addSql('ALTER TABLE session_exercise DROP FOREIGN KEY FK_2576B574613FECDF');
        $this->addSql('ALTER TABLE session_exercise DROP FOREIGN KEY FK_2576B574E934951A');
        $this->addSql('ALTER TABLE session_exercise DROP FOREIGN KEY FK_2576B57432133CDA');
        $this->addSql('ALTER TABLE set_log DROP FOREIGN KEY FK_F797630D156D8B6D');
        $this->addSql('ALTER TABLE workout_session DROP FOREIGN KEY FK_AC82B97C5D827F7C');
        $this->addSql('DROP TABLE coach_athlete');
        $this->addSql('DROP TABLE exercise');
        $this->addSql('DROP TABLE program');
        $this->addSql('DROP TABLE program_day');
        $this->addSql('DROP TABLE program_exercise');
        $this->addSql('DROP TABLE program_week');
        $this->addSql('DROP TABLE session_exercise');
        $this->addSql('DROP TABLE set_log');
        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE workout_session');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
