<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231030000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $ticket = $this->sm->introspectTableByUnquotedName('ticket');
        $marked = $ticket->edit()
            ->addColumn(Column::editor()->setUnquotedName('kind')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($ticket, $marked)) as $sql) {
            $this->addSql($sql);
        }
    }
}
