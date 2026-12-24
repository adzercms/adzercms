<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225110000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $orders = $this->sm->introspectTableByUnquotedName('shop_order');
        $sold = $orders->edit()
            ->addColumn(Column::editor()->setUnquotedName('lapsed')->setTypeName(Types::BOOLEAN)->setDefaultValue(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('sold_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_order_sold')->setUnquotedColumnNames('sold_at')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($orders, $sold)) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql("UPDATE shop_order SET sold_at = arrived WHERE status <> 'cancelled' AND (paid = TRUE OR status = 'done')");
    }
}
