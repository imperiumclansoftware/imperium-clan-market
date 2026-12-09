<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130083721 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes (nom, suspension), clés API personnelles, soumissions, URL des sources, retraits (plugins, versions, traductions).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE market_api_key (id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, name VARCHAR(80) NOT NULL, prefix VARCHAR(16) NOT NULL, secret_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C084051DB390A88D ON market_api_key (secret_hash)');
        $this->addSql('CREATE INDEX IDX_C084051DA76ED395 ON market_api_key (user_id)');
        $this->addSql('CREATE TABLE market_submission (id UUID NOT NULL, status VARCHAR(16) NOT NULL, plugin_id VARCHAR(64) DEFAULT NULL, version VARCHAR(32) DEFAULT NULL, locales JSON NOT NULL, scan JSON DEFAULT NULL, message VARCHAR(1000) DEFAULT \'\' NOT NULL, quarantine_file VARCHAR(64) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, kind VARCHAR(16) NOT NULL, channel VARCHAR(16) NOT NULL, original_name VARCHAR(255) NOT NULL, source_url VARCHAR(255) DEFAULT NULL, changelog TEXT DEFAULT \'\' NOT NULL, reviewer_id UUID DEFAULT NULL, submitter_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX market_submission_status ON market_submission (status, created_at)');
        $this->addSql('CREATE INDEX IDX_B5FB0EEF70574616 ON market_submission (reviewer_id)');
        $this->addSql('CREATE INDEX IDX_B5FB0EEF919E5513 ON market_submission (submitter_id)');
        $this->addSql('ALTER TABLE market_api_key ADD CONSTRAINT FK_C084051DA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE market_submission ADD CONSTRAINT FK_B5FB0EEF70574616 FOREIGN KEY (reviewer_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE market_submission ADD CONSTRAINT FK_B5FB0EEF919E5513 FOREIGN KEY (submitter_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD display_name VARCHAR(80) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD enabled BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD source_url VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD translatable_sources JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD disabled_reason VARCHAR(500) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD owner_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE market_plugin ADD CONSTRAINT FK_C9CA8C987E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_C9CA8C987E3C61F9 ON market_plugin (owner_id)');
        $this->addSql('ALTER TABLE market_translation_pack ADD disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE market_translation_pack ADD disabled_reason VARCHAR(500) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE plugin_release ADD disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE plugin_release ADD disabled_reason VARCHAR(500) DEFAULT \'\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE market_api_key DROP CONSTRAINT FK_C084051DA76ED395');
        $this->addSql('ALTER TABLE market_submission DROP CONSTRAINT FK_B5FB0EEF70574616');
        $this->addSql('ALTER TABLE market_submission DROP CONSTRAINT FK_B5FB0EEF919E5513');
        $this->addSql('DROP TABLE market_api_key');
        $this->addSql('DROP TABLE market_submission');
        $this->addSql('ALTER TABLE app_user DROP display_name');
        $this->addSql('ALTER TABLE app_user DROP enabled');
        $this->addSql('ALTER TABLE app_user DROP created_at');
        $this->addSql('ALTER TABLE app_user DROP last_login_at');
        $this->addSql('ALTER TABLE market_plugin DROP CONSTRAINT FK_C9CA8C987E3C61F9');
        $this->addSql('DROP INDEX IDX_C9CA8C987E3C61F9');
        $this->addSql('ALTER TABLE market_plugin DROP source_url');
        $this->addSql('ALTER TABLE market_plugin DROP translatable_sources');
        $this->addSql('ALTER TABLE market_plugin DROP disabled_at');
        $this->addSql('ALTER TABLE market_plugin DROP disabled_reason');
        $this->addSql('ALTER TABLE market_plugin DROP owner_id');
        $this->addSql('ALTER TABLE market_translation_pack DROP disabled_at');
        $this->addSql('ALTER TABLE market_translation_pack DROP disabled_reason');
        $this->addSql('ALTER TABLE plugin_release DROP disabled_at');
        $this->addSql('ALTER TABLE plugin_release DROP disabled_reason');
    }
}
