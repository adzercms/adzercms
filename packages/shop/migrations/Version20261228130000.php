<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228130000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (['shop_category', 'shop_product'] as $name) {
            $table = $this->sm->introspectTableByUnquotedName($name);
            $classified = $table->edit()
                ->addColumn(Column::editor()->setUnquotedName('commodity_code')->setTypeName(Types::STRING)->setLength(12)->setNotNull(false)->create())
                ->create();
            foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($table, $classified)) as $sql) {
                $this->addSql($sql);
            }
        }
    }
}
