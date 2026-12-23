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

final class Version20261224120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $order = $this->sm->introspectTableByUnquotedName('shop_order');
        $free = $order->edit()
            ->dropForeignKeyConstraintByUnquotedName('fk_shop_order_payer')
            ->dropIndexByUnquotedName('idx_shop_order_payer')
            ->create();
        $open = $free->edit()
            ->renameColumnByUnquotedName('payer_id', 'buyer_id')
            ->addColumn(Column::editor()->setUnquotedName('refunded')->setTypeName(Types::BOOLEAN)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('deadline')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create())
            ->create();
        $closed = $open->edit()
            ->modifyColumnByUnquotedName('refunded', static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            })
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_order_buyer')->setUnquotedColumnNames('buyer_id')->create())
            ->addForeignKeyConstraint(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_order_buyer')
                    ->setUnquotedReferencingColumnNames('buyer_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->create();

        $this->alter($order, $free);
        $this->alter($free, $open);
        $this->addSql("UPDATE shop_order SET refunded = CASE WHEN payment = 'balance' AND NOT paid THEN TRUE ELSE FALSE END");
        $this->alter($open, $closed);
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
