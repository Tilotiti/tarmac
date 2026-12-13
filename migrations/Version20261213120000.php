<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date de lecture des nouveautés, posée à maintenant pour les comptes existants';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD news_read_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        // Les anciens articles, repris dans docs/news, ne doivent pas allumer la pastille le jour du déploiement
        $this->addSql('UPDATE "user" SET news_read_at = NOW()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP news_read_at');
    }
}
