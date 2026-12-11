<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Die Redaktion meldet sich jetzt wie „Meine Mitgliedschaft“ mit einem sechsstelligen Code aus der
 * Mail im selben Tab an statt über einen Anmeldelink. Bestehende Anmeldelinks (höchstens 30 Minuten
 * gültig) werden gelöscht. Eine gespeicherte Vorlage „Anmeldelink: Redaktion“ passt mit Link nicht
 * mehr zum Ablauf und wird entfernt; es gilt dann der Standardtext der Vorlage `admin_login_code`.
 */
final class Version20261211090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Redaktion: Anmeldecode statt Anmeldelink (admin_login_token.code_hash, failed_attempts), alte Anmeldelink-Vorlage entfernen.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM admin_login_token');
        $this->addSql('ALTER TABLE admin_login_token ADD code_hash VARCHAR(255) NOT NULL, ADD failed_attempts INT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE INDEX idx_admin_login_token_email ON admin_login_token (email)');
        $this->addSql("DELETE FROM mail_template WHERE template_key = 'admin_login_magic_link'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM admin_login_token');
        $this->addSql('DROP INDEX idx_admin_login_token_email ON admin_login_token');
        $this->addSql('ALTER TABLE admin_login_token DROP code_hash, DROP failed_attempts');
        $this->addSql("DELETE FROM mail_template WHERE template_key = 'admin_login_code'");
    }
}
