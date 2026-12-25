<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $item = $this->sm->introspectTableByUnquotedName('shop_order_item');
        $restocked = $item->edit()
            ->addColumn(Column::editor()->setUnquotedName('restocked')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($item, $restocked)) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql('UPDATE shop_order_item SET restocked = returned WHERE returned > 0');
    }
}
