<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Exception\AbortMigration;

/**
 * Wie Version20260930140000: Die neue Tabelle erhält dieselbe Sortierung wie `event_schedule`, sonst
 * scheitert der Fremdschlüssel je nach Standard-Sortierung des Servers mit errno 150 (so auf Prod
 * geschehen); die Schritte laufen nur, wenn sie noch fehlen.
 */
final class Version20261201090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds event_schedule_image (weitere Bilder einer Veranstaltung unter dem Hauptbild).';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $collation = $this->connection->fetchOne(
            "SELECT table_collation FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'event_schedule'",
        );
        if (!is_string($collation) || preg_match('/^utf8mb4_[a-z0-9_]+$/', $collation) !== 1) {
            throw new AbortMigration('Die Sortierung der Tabelle event_schedule konnte nicht ermittelt werden.');
        }

        if (!$schema->hasTable('event_schedule_image')) {
            $this->addSql(sprintf(
                'CREATE TABLE event_schedule_image (id VARCHAR(36) NOT NULL, schedule_id VARCHAR(36) NOT NULL, position INT NOT NULL, '
                .'url VARCHAR(255) NOT NULL, alt VARCHAR(255) DEFAULT NULL, '
                .'INDEX idx_event_schedule_image_schedule_position (schedule_id, position), INDEX IDX_E6207270A40BC2D5 (schedule_id), '
                .'PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE %s ENGINE = InnoDB',
                $collation,
            ));
        } else {
            $image = $schema->getTable('event_schedule_image');
            $this->addSql(sprintf('ALTER TABLE event_schedule_image CONVERT TO CHARACTER SET utf8mb4 COLLATE %s', $collation));
            if (!$image->hasIndex('IDX_E6207270A40BC2D5')) {
                $this->addSql('CREATE INDEX IDX_E6207270A40BC2D5 ON event_schedule_image (schedule_id)');
            }
            if ($image->getForeignKeys() !== []) {
                return;
            }
        }
        $this->addSql('ALTER TABLE event_schedule_image ADD CONSTRAINT FK_E6207270A40BC2D5 FOREIGN KEY (schedule_id) REFERENCES event_schedule (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE event_schedule_image');
    }
}
