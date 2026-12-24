<?php

declare(strict_types=1);

namespace AdzerCMS\Stock\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $level = Table::editor()
            ->setUnquotedName('stock_level')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('product_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('variant_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('quantity')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_stock_level_product')->setUnquotedColumnNames('product_id', 'quantity')->create(),
                Index::editor()->setUnquotedName('uniq_stock_level_variant')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('variant_id')->create(),
            )
            ->setForeignKeyConstraints(
                self::reference('fk_stock_level_product', 'product_id', 'shop_product'),
                self::reference('fk_stock_level_variant', 'variant_id', 'shop_variant'),
            )
            ->create();

        $hold = Table::editor()
            ->setUnquotedName('stock_hold')
            ->setColumns(
                Column::editor()->setUnquotedName('item_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('level_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('quantity')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('item_id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_stock_hold_level')->setUnquotedColumnNames('level_id')->create())
            ->setForeignKeyConstraints(
                self::reference('fk_stock_hold_item', 'item_id', 'shop_order_item'),
                self::reference('fk_stock_hold_level', 'level_id', 'stock_level'),
            )
            ->create();

        foreach ([$level, $hold] as $table) {
            foreach ($this->platform->getCreateTableSQL($table) as $sql) {
                $this->addSql($sql);
            }
        }
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     * @param non-empty-string $table
     */
    private static function reference(string $name, string $column, string $table): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames($column)
            ->setUnquotedReferencedTableName($table)
            ->setUnquotedReferencedColumnNames('id')
            ->setOnDeleteAction(ReferentialAction::CASCADE)
            ->create();
    }
}
