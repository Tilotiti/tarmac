<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pays des aérodromes (code ISO), avant l\'import des terrains européens';
    }

    public function up(Schema $schema): void
    {
        // Tous les aérodromes déjà en base viennent de l'import français
        $this->addSql("ALTER TABLE aerodrome ADD country VARCHAR(2) DEFAULT 'FR' NOT NULL");
        $this->addSql('ALTER TABLE aerodrome ALTER country DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE aerodrome DROP country');
    }
}
