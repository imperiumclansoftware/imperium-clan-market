<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261125132730 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial : utilisateurs, plugins du catalogue et versions publiées.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id UUID NOT NULL, roles JSON NOT NULL, password VARCHAR(255) DEFAULT NULL, email VARCHAR(180) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE TABLE market_plugin (id UUID NOT NULL, name VARCHAR(80) NOT NULL, vendor VARCHAR(80) NOT NULL, summary VARCHAR(300) NOT NULL, description TEXT NOT NULL, latest_version VARCHAR(32) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, plugin_id VARCHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C9CA8C98EC942BCF ON market_plugin (plugin_id)');
        $this->addSql('CREATE TABLE plugin_release (id UUID NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, version VARCHAR(32) NOT NULL, core_constraint VARCHAR(64) NOT NULL, changelog TEXT NOT NULL, size INT NOT NULL, sha256 VARCHAR(64) NOT NULL, key_id VARCHAR(64) NOT NULL, signature VARCHAR(100) NOT NULL, storage_file VARCHAR(64) NOT NULL, plugin_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5CE594FDEC942BCFBF1CD3C3 ON plugin_release (plugin_id, version)');
        $this->addSql('CREATE INDEX IDX_5CE594FDEC942BCF ON plugin_release (plugin_id)');
        $this->addSql('ALTER TABLE plugin_release ADD CONSTRAINT FK_5CE594FDEC942BCF FOREIGN KEY (plugin_id) REFERENCES market_plugin (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE plugin_release DROP CONSTRAINT FK_5CE594FDEC942BCF');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE market_plugin');
        $this->addSql('DROP TABLE plugin_release');
    }
}
