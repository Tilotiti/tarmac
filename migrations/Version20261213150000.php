<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lien avec un compte Google ou Microsoft';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD google_subject VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD microsoft_subject VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_GOOGLE_SUBJECT ON "user" (google_subject)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_MICROSOFT_SUBJECT ON "user" (microsoft_subject)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_USER_GOOGLE_SUBJECT');
        $this->addSql('DROP INDEX UNIQ_USER_MICROSOFT_SUBJECT');
        $this->addSql('ALTER TABLE "user" DROP google_subject');
        $this->addSql('ALTER TABLE "user" DROP microsoft_subject');
    }
}
