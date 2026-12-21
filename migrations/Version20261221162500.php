<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Un paiement confirmé mais pas encore utilisé est rattaché au compte (et non plus à la session du navigateur).
 */
final class Version20261221162500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Achat en attente rattaché au compte';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD COLUMN IF NOT EXISTS achat_en_attente VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP COLUMN IF EXISTS achat_en_attente');
    }
}
