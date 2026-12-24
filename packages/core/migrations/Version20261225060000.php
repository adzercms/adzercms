<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225060000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $table = $this->sm->introspectTableByUnquotedName('users');
        $changed = $table->edit()->addColumn(Column::editor()->setUnquotedName('zone')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create())->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($table, $changed)) as $sql) {
            $this->addSql($sql);
        }
    }
}
