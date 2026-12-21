<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 *
 * Paiement Stripe : la session de paiement qui a servi à créer un voyage.
 */
final class Version20261221111500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Voyage : session de paiement Stripe';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE voyage ADD COLUMN IF NOT EXISTS stripe_session VARCHAR(120) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_voyage_stripe_session ON voyage (stripe_session)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS uniq_voyage_stripe_session');
        $this->addSql('ALTER TABLE voyage DROP COLUMN IF EXISTS stripe_session');
    }
}
