<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223063000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $blocks = Table::editor()
            ->setUnquotedName('builder_saved_blocks')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('position')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('style')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(120)->create(),
                Column::editor()->setUnquotedName('type')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('field_values')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('project_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_builder_saved_blocks_project')->setUnquotedColumnNames('project_id', 'position')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_builder_saved_blocks_project')
                    ->setUnquotedReferencingColumnNames('project_id')
                    ->setUnquotedReferencedTableName('builder_projects')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$blocks]) as $sql) {
            $this->addSql($sql);
        }
    }
}
