<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224100000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $product = $this->sm->introspectTableByUnquotedName('shop_product');
        $open = $product->edit()
            ->addColumn(Column::editor()->setUnquotedName('lowest')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->setNotNull(false)->create())
            ->create();
        $closed = $open->edit()
            ->modifyColumnByUnquotedName('lowest', static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            })
            ->addIndex(Index::editor()->setUnquotedName('idx_shop_product_active_lowest')->setUnquotedColumnNames('active', 'lowest')->create())
            ->create();

        $this->alter($product, $open);
        $this->addSql('UPDATE shop_product SET lowest = COALESCE((SELECT MIN(v.price) FROM shop_variant v WHERE v.product_id = shop_product.id), price, 0)');
        $this->alter($open, $closed);
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
