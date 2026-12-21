<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261220171230 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE album ADD fond JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE page_canevas ADD fond JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE page_canevas ADD textes JSON DEFAULT \'[]\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE album DROP fond');
        $this->addSql('ALTER TABLE page_canevas DROP fond');
        $this->addSql('ALTER TABLE page_canevas DROP textes');
    }
}
