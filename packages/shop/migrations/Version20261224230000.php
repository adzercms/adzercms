<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224230000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('shop_product');
        $counted = $listed->edit()
            ->addColumn(Column::editor()->setUnquotedName('sold')->setTypeName(Types::INTEGER)->setDefaultValue(0)->create())
            ->addColumn(Column::editor()->setUnquotedName('popular')->setTypeName(Types::BOOLEAN)->setDefaultValue(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $counted)) as $sql) {
            $this->addSql($sql);
        }
    }
}
