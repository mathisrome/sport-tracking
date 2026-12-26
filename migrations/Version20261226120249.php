<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The drops of a drop set (App\Entity\SetDrop).
 */
final class Version20261226120249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop sets: the drops logged with each set';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE set_drop (id INT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, reps SMALLINT NOT NULL, rpe NUMERIC(3, 1) DEFAULT NULL, `load` NUMERIC(7, 3) DEFAULT NULL, load_unit VARCHAR(2) DEFAULT NULL, load_label VARCHAR(50) DEFAULT NULL, set_log_id INT NOT NULL, UNIQUE INDEX UNIQ_SET_DROP_POSITION (set_log_id, position), INDEX IDX_E5D2E7AB4E226817 (set_log_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('ALTER TABLE set_drop ADD CONSTRAINT FK_E5D2E7AB4E226817 FOREIGN KEY (set_log_id) REFERENCES set_log (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE set_drop ADD CONSTRAINT CHK_SET_DROP_LOAD_UNIT CHECK ((`load` IS NULL) = (load_unit IS NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE set_drop');
    }
}
