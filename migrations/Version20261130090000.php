<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds member_change (Änderungshistorie der Mitglieder: wann, wer, über welche Funktion, welche Felder).';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('member_change');
        $table->addColumn('id', 'string', ['length' => 36]);
        $table->addColumn('member_id', 'string', ['length' => 36]);
        $table->addColumn('kind', 'string', ['length' => 20]);
        $table->addColumn('action', 'string', ['length' => 40, 'notnull' => false]);
        $table->addColumn('actor_type', 'string', ['length' => 20]);
        $table->addColumn('actor_display_name', 'string', ['length' => 180, 'notnull' => false]);
        $table->addColumn('occurred_at', 'datetime_immutable');
        $table->addColumn('occurred_at_micros', 'bigint');
        $table->addColumn('field_changes', 'json');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['member_id', 'occurred_at_micros'], 'idx_member_change_member_micros');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('member_change');
    }
}
