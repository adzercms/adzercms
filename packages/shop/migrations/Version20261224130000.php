<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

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

final class Version20261224130000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $order = $this->sm->introspectTableByUnquotedName('shop_order');
        $closed = $order->edit()
            ->dropIndexByUnquotedName('idx_shop_order_payment')
            ->dropColumnByUnquotedName('payment_id')
            ->create();
        $payment = Table::editor()
            ->setUnquotedName('shop_order_payment')
            ->setColumns(
                Column::editor()->setUnquotedName('payment_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('order_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('payment_id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_shop_order_payment_order')->setUnquotedColumnNames('order_id')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_order_payment_order')
                    ->setUnquotedReferencingColumnNames('order_id')
                    ->setUnquotedReferencedTableName('shop_order')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($payment) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql('INSERT INTO shop_order_payment (payment_id, order_id) SELECT payment_id, id FROM shop_order WHERE payment_id IS NOT NULL');
        $this->addSql(\sprintf("UPDATE shop_order SET deadline = %s WHERE status = 'awaiting' AND deadline IS NULL", $this->platform->getDateAddDaysExpression('CURRENT_TIMESTAMP', '3')));
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($order, $closed)) as $sql) {
            $this->addSql($sql);
        }
    }
}
