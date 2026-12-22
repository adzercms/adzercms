<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222110000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $logins = $this->sm->introspectTableByUnquotedName('login');
        $journal = $logins->edit()
            ->addColumn(Column::editor()->setUnquotedName('live')->setTypeName(Types::BOOLEAN)->setDefaultValue(true)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($logins, $journal)) as $sql) {
            $this->addSql($sql);
        }
    }
}
