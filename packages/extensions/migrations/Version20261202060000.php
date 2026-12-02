<?php

declare(strict_types=1);

namespace AdzerCMS\Extensions\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202060000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('extension');
        $advertised = $listed->edit()
            ->addColumn(Column::editor()->setUnquotedName('advertisement')->setTypeName(Types::GUID)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $advertised)) as $sql) {
            $this->addSql($sql);
        }

        $placement = Table::editor()
            ->setUnquotedName('extension_placement')
            ->addColumn(Column::editor()->setUnquotedName('advertisement')->setTypeName(Types::GUID)->create())
            ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('advertisement')->create())
            ->create();

        foreach ($this->platform->getCreateTableSQL($placement) as $sql) {
            $this->addSql($sql);
        }
    }
}
