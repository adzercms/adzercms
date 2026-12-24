<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224235000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $order = $this->sm->introspectTableByUnquotedName('shop_order');
        $followed = $order->edit()
            ->addColumn(Column::editor()->setUnquotedName('fulfillment_id')->setTypeName(Types::GUID)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('uniq_shop_order_fulfillment')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('fulfillment_id')->create())
            ->create();
        $item = $this->sm->introspectTableByUnquotedName('shop_order_item');
        $purchased = $item->edit()
            ->addColumn(Column::editor()->setUnquotedName('purchase_id')->setTypeName(Types::GUID)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('returned')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_order_item_purchase')->setUnquotedColumnNames('purchase_id')->create())
            ->create();

        foreach ([[$order, $followed], [$item, $purchased]] as [$former, $table]) {
            foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($former, $table)) as $sql) {
                $this->addSql($sql);
            }
        }
    }
}
