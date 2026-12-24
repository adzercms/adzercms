<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227090000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $product = $this->sm->introspectTableByUnquotedName('shop_product');
        $removable = $product->edit()
            ->addColumn(Column::editor()->setUnquotedName('removed')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_product_removed')->setUnquotedColumnNames('removed')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($product, $removable)) as $sql) {
            $this->addSql($sql);
        }
    }
}
