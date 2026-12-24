<?php

declare(strict_types=1);

namespace AdzerCMS\BuilderProjects\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224223000 extends AbstractMigration
{
    private const KEYS = ['access.%', 'catalog.%', 'event.%', 'notice.%', 'project.%', 'projects.%', 'show.%', 'templates.%', 'transfer.%', 'version.%', 'refusal.cover', 'refusal.empty', 'refusal.personal', 'refusal.projects', 'refusal.recipient%'];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $this->mark();

        $saved = Table::editor()
            ->setUnquotedName('builder_project_saved_blocks')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('style')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('anchor')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('windowed')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(120)->create(),
                Column::editor()->setUnquotedName('type')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('field_values')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('project_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_builder_project_saved_blocks_project')->setUnquotedColumnNames('project_id', 'position')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_builder_project_saved_blocks_project')
                    ->setUnquotedReferencingColumnNames('project_id')
                    ->setUnquotedReferencedTableName('builder_projects')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();
        foreach ($this->platform->getCreateTablesSQL([$saved]) as $sql) {
            $this->addSql($sql);
        }
        if ($this->sm->introspectTableByUnquotedName('builder_saved_blocks')->hasColumn('project_id')) {
            $columns = 'position, style, anchor, windowed, name, type, field_values, project_id';
            $this->addSql('INSERT INTO builder_project_saved_blocks ('.$columns.') SELECT '.$columns.' FROM builder_saved_blocks WHERE project_id IS NOT NULL ORDER BY id');
        }

        foreach (['texts' => 'message', 'text_place' => 'message', 'notice' => 'event'] as $table => $column) {
            foreach (self::KEYS as $key) {
                $this->addSql('UPDATE '.$table.' SET '.$column." = CONCAT('builderprojects', SUBSTRING(".$column.', 8)) WHERE '.$column.' LIKE ?', ['builder.'.$key]);
            }
        }
    }

    private function mark(): void
    {
        $blocks = $this->sm->introspectTableByUnquotedName('builder_project_blocks');
        if ($blocks->hasColumn('windowed')) {
            return;
        }
        $open = $blocks->edit()
            ->addColumn(Column::editor()->setUnquotedName('anchor')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('windowed')->setTypeName(Types::BOOLEAN)->setNotNull(false)->create())
            ->create();
        $closed = $open->edit()
            ->modifyColumnByUnquotedName('windowed', static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            })
            ->create();

        $this->alter($blocks, $open);
        $this->addSql('UPDATE builder_project_blocks SET windowed = FALSE');
        $this->alter($open, $closed);
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
