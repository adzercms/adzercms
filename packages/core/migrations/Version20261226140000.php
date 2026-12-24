<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226140000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $users = $this->sm->introspectTableByUnquotedName('users');
        $restricted = $users->edit()
            ->addColumn(Column::editor()->setUnquotedName('restricted_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('restricted_until')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($users, $restricted)) as $sql) {
            $this->addSql($sql);
        }
    }
}
