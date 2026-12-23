<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261223144817 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Devices that receive a user\'s notifications (#30)';
    }

    /** MariaDB commits each DDL statement by itself: no transaction around it. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE push_subscription (id INT AUTO_INCREMENT NOT NULL, endpoint VARCHAR(2048) NOT NULL, endpoint_hash VARCHAR(64) NOT NULL, p256dh_key VARCHAR(100) NOT NULL, auth_key VARCHAR(50) NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, registered_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_PUSH_SUBSCRIPTION_ENDPOINT (endpoint_hash), INDEX IDX_562830F3A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_as_cs`');
        $this->addSql('ALTER TABLE push_subscription ADD CONSTRAINT FK_562830F3A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE push_subscription DROP FOREIGN KEY FK_562830F3A76ED395');
        $this->addSql('DROP TABLE push_subscription');
    }
}
