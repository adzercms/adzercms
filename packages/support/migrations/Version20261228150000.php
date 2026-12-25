<?php

declare(strict_types=1);

namespace AdzerCMS\Support\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228150000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $ticket = $this->sm->introspectTableByUnquotedName('ticket');
        $unmarked = $ticket->edit()->dropColumnByUnquotedName('staff_notified_at')->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($ticket, $unmarked)) as $sql) {
            $this->addSql($sql);
        }
    }
}
