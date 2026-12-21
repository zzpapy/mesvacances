<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Essai gratuit : un voyage peut être un essai (limité en durée et en photos).
 */
final class Version20261221113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Voyage : essai gratuit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE voyage ADD COLUMN IF NOT EXISTS essai BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE voyage DROP COLUMN IF EXISTS essai');
    }
}
