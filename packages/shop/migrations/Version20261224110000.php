<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224110000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $item = $this->sm->introspectTableByUnquotedName('shop_order_item');
        $open = $item->edit()
            ->addColumn(Column::editor()->setUnquotedName('variant_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('delivered')->setTypeName(Types::BOOLEAN)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('subject')->setTypeName(Types::STRING)->setLength(32)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_order_item_variant')->setUnquotedColumnNames('variant_id')->create())
            ->addForeignKeyConstraint(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_order_item_variant')
                    ->setUnquotedReferencingColumnNames('variant_id')
                    ->setUnquotedReferencedTableName('shop_variant')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->create();
        $closed = $open->edit()
            ->modifyColumnByUnquotedName('delivered', static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            })
            ->create();

        $this->alter($item, $open);
        $this->addSql('UPDATE shop_order_item SET delivered = TRUE');
        $this->alter($open, $closed);
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
