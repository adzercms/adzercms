<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225090000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (['shop_category', 'shop_product', 'shop_variant'] as $name) {
            $table = $this->sm->introspectTableByUnquotedName($name);
            $translated = $table->edit()
                ->addColumn(Column::editor()->setUnquotedName('translations')->setTypeName(Types::JSON)->setNotNull(false)->create())
                ->create();

            foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($table, $translated)) as $sql) {
                $this->addSql($sql);
            }
        }
    }
}
