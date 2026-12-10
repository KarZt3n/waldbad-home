<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * „Meine Mitgliedschaft“ meldet sich jetzt mit einem sechsstelligen Code aus der Mail im selben Tab
 * an statt über Link und Passwort; danach trägt eine Sitzung (`session_hash`, httpOnly-Cookie) die
 * Anmeldung. Bestehende Zugänge stammen aus dem alten Ablauf (höchstens
 * 30 Minuten gültig) und werden gelöscht. Eine gespeicherte Vorlage „Zugangslink: Meine
 * Mitgliedschaft“ passt mit Link und Passwort nicht mehr zum Ablauf und wird entfernt; es gilt dann
 * der neue Standardtext der Vorlage `member_access_code`.
 */
final class Version20261210090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Meine Mitgliedschaft: Zugangscode statt Passwort und Sitzung (member_access_token.code_hash, failed_attempts, session_hash), alte Zugangslink-Vorlage entfernen.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM member_access_token');
        $this->addSql('ALTER TABLE member_access_token CHANGE password_hash code_hash VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE member_access_token ADD failed_attempts INT DEFAULT 0 NOT NULL, ADD session_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_member_access_session_hash ON member_access_token (session_hash)');
        $this->addSql("DELETE FROM mail_template WHERE template_key = 'member_access_magic_link'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM member_access_token');
        $this->addSql('DROP INDEX uniq_member_access_session_hash ON member_access_token');
        $this->addSql('ALTER TABLE member_access_token DROP failed_attempts, DROP session_hash');
        $this->addSql('ALTER TABLE member_access_token CHANGE code_hash password_hash VARCHAR(255) NOT NULL');
        $this->addSql("DELETE FROM mail_template WHERE template_key = 'member_access_code'");
    }
}
