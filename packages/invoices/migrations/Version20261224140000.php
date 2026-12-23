<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224140000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('invoice');
        $billed = $listed->edit()
            ->addColumn(Column::editor()->setUnquotedName('subject')->setTypeName(Types::STRING)->setLength(32)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('items')->setTypeName(Types::JSON)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('acted')->setTypeName(Types::BOOLEAN)->setDefaultValue(true)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $billed)) as $sql) {
            $this->addSql($sql);
        }
    }
}
