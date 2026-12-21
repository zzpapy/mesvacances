<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261220134407 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE voyage ADD lieu_nom VARCHAR(160) DEFAULT NULL');
        $this->addSql('ALTER TABLE voyage ADD lieu_lat DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE voyage ADD lieu_lng DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE voyage DROP lieu_nom');
        $this->addSql('ALTER TABLE voyage DROP lieu_lat');
        $this->addSql('ALTER TABLE voyage DROP lieu_lng');
    }
}
