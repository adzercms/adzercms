<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224234000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $whole = $this->sm->introspectTableByUnquotedName('shop_order');
        $split = $whole->edit()
            ->addColumn(Column::editor()->setUnquotedName('from_balance')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->setDefaultValue('0.00')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($whole, $split)) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql("UPDATE shop_order SET from_balance = total WHERE payment = 'balance'");
    }
}
