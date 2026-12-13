<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date de la dernière visite d\'un membre dans son club';
    }

    public function up(Schema $schema): void
    {
        // Les visites d'avant cette migration sont inconnues : la colonne reste vide.
        $this->addSql('ALTER TABLE membership ADD last_visit_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE membership DROP last_visit_at');
    }
}
