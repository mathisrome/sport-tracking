<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129114357 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the profile fields of user: names, photo, automatic rest, notification preferences';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE "user" ADD first_name VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD last_name VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD avatar_path VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD auto_start_rest BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE "user" ADD notification_prefs JSON DEFAULT \'{}\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE "user" DROP first_name');
        $this->addSql('ALTER TABLE "user" DROP last_name');
        $this->addSql('ALTER TABLE "user" DROP avatar_path');
        $this->addSql('ALTER TABLE "user" DROP auto_start_rest');
        $this->addSql('ALTER TABLE "user" DROP notification_prefs');
    }
}
