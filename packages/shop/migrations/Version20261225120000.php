<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225120000 extends AbstractMigration
{
    private const array ITEM = ['barcode' => 14, 'parcel_weight' => null, 'parcel_length' => null, 'parcel_width' => null, 'parcel_height' => null];
    private const array TABLES = ['shop_product' => ['brand' => 100] + self::ITEM, 'shop_variant' => self::ITEM];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $comparator = $this->sm->createComparator();
        foreach (self::TABLES as $name => $columns) {
            $table = $this->sm->introspectTableByUnquotedName($name);
            $changed = $table->edit();
            foreach ($columns as $column => $length) {
                $added = Column::editor()->setUnquotedName($column)->setNotNull(false);
                $changed->addColumn((null === $length ? $added->setTypeName(Types::INTEGER) : $added->setTypeName(Types::STRING)->setLength($length))->create());
            }
            foreach ($this->platform->getAlterTableSQL($comparator->compareTables($table, $changed->create())) as $sql) {
                $this->addSql($sql);
            }
        }
    }
}
