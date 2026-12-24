<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226100000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $product = $this->sm->introspectTableByUnquotedName('shop_product');
        $indexed = $product->edit()
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_product_active_sold')->setUnquotedColumnNames('active', 'sold', 'id')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($product, $indexed)) as $sql) {
            $this->addSql($sql);
        }
    }
}
