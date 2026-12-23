<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224090000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $category = $this->sm->introspectTableByUnquotedName('shop_category');
        $nested = $category->edit()
            ->addColumn(Column::editor()->setUnquotedName('parent_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_category_parent')->setUnquotedColumnNames('parent_id')->create())
            ->addForeignKeyConstraint(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_category_parent')
                    ->setUnquotedReferencingColumnNames('parent_id')
                    ->setUnquotedReferencedTableName('shop_category')
                    ->setUnquotedReferencedColumnNames('id')
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($category, $nested)) as $sql) {
            $this->addSql($sql);
        }
    }
}
