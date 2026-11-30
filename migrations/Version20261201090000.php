<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds event_schedule_image (weitere Bilder einer Veranstaltung unter dem Hauptbild).';
    }

    public function up(Schema $schema): void
    {
        $image = $schema->createTable('event_schedule_image');
        $image->addColumn('id', 'string', ['length' => 36]);
        $image->addColumn('schedule_id', 'string', ['length' => 36]);
        $image->addColumn('position', 'integer');
        $image->addColumn('url', 'string', ['length' => 255]);
        $image->addColumn('alt', 'string', ['length' => 255, 'notnull' => false]);
        $image->setPrimaryKey(['id']);
        $image->addIndex(['schedule_id', 'position'], 'idx_event_schedule_image_schedule_position');
        $image->addForeignKeyConstraint('event_schedule', ['schedule_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('event_schedule_image');
    }
}
