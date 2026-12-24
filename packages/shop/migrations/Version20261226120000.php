<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $order = $this->sm->introspectTableByUnquotedName('shop_order');
        $this->alter($order, $order->edit()
            ->addColumn(Column::editor()->setUnquotedName('currency')->setTypeName(Types::STRING)->setLength(3)->setDefaultValue('RUB')->create())
            ->addColumn(Column::editor()->setUnquotedName('zone')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create())
            ->create());

        $item = $this->sm->introspectTableByUnquotedName('shop_order_item');
        $this->alter($item, $item->edit()
            ->addColumn(Column::editor()->setUnquotedName('translations')->setTypeName(Types::JSON)->setNotNull(false)->create())
            ->create());
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
