<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231220000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $entry = $this->sm->introspectTableByUnquotedName('ledger_entry');
        $summed = $entry->edit()
            ->addIndex(Index::editor()->setUnquotedName('idx_ledger_kind_sum')->setUnquotedColumnNames('currency', 'kind', 'user_id', 'amount')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($entry, $summed)) as $sql) {
            $this->addSql($sql);
        }
    }
}
