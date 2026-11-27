<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127143631 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add user.weight_unit (unit loads are typed and displayed in, default kg)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD weight_unit VARCHAR(2) DEFAULT \'kg\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP weight_unit');
    }
}
