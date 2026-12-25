<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228140000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $item = $this->sm->introspectTableByUnquotedName('opotopo_item');
        $answered = $item->edit()
            ->addColumn(Column::editor()->setUnquotedName('error_text')->setTypeName(Types::TEXT)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('remarks')->setTypeName(Types::JSON)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('git_source')->setTypeName(Types::JSON)->setNotNull(false)->create())
            ->create();
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($item, $answered)) as $sql) {
            $this->addSql($sql);
        }

        $this->addSql('UPDATE opotopo_item SET fingerprint = NULL');
        $this->addSql($this->platform->getDropTableSQL('opotopo_git_source'));
    }
}
