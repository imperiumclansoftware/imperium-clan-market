<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130074726 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Jetons d’instance, contributions de traductions (modération) et paquets de traductions diffusés.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE market_instance (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, name VARCHAR(80) NOT NULL, token_hash VARCHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AF81A416B3BC57DA ON market_instance (token_hash)');
        $this->addSql('CREATE TABLE market_translation_contribution (id UUID NOT NULL, status VARCHAR(16) NOT NULL, reason VARCHAR(500) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, domain VARCHAR(64) NOT NULL, locale VARCHAR(16) NOT NULL, entries JSON NOT NULL, instance_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX market_translation_contribution_status ON market_translation_contribution (status, created_at)');
        $this->addSql('CREATE INDEX IDX_B7C3405B3A51721D ON market_translation_contribution (instance_id)');
        $this->addSql('CREATE TABLE market_translation_pack (id UUID NOT NULL, version INT NOT NULL, entries JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, domain VARCHAR(64) NOT NULL, locale VARCHAR(16) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX market_translation_pack_key ON market_translation_pack (domain, locale)');
        $this->addSql('ALTER TABLE market_translation_contribution ADD CONSTRAINT FK_B7C3405B3A51721D FOREIGN KEY (instance_id) REFERENCES market_instance (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE market_translation_contribution DROP CONSTRAINT FK_B7C3405B3A51721D');
        $this->addSql('DROP TABLE market_instance');
        $this->addSql('DROP TABLE market_translation_contribution');
        $this->addSql('DROP TABLE market_translation_pack');
    }
}
