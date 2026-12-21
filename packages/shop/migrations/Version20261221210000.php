<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221210000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $order = $this->sm->introspectTableByUnquotedName('shop_order');
        $paid = $order->edit()
            ->addColumn(Column::editor()->setUnquotedName('payer_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_order_payer')->setUnquotedColumnNames('payer_id')->create())
            ->addForeignKeyConstraint(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_order_payer')
                    ->setUnquotedReferencingColumnNames('payer_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($order, $paid)) as $sql) {
            $this->addSql($sql);
        }
    }
}
