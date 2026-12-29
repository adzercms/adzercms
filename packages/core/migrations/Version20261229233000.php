<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229233000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $entries = $this->sm->introspectTableByUnquotedName('journal_entry');
        $numbered = $entries->edit()
            ->addColumn(Column::editor()->setUnquotedName('record_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_journal_entry_record_created_at')->setUnquotedColumnNames('kind', 'record_id', 'created_at')->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($entries, $numbered)) as $sql) {
            $this->addSql($sql);
        }
    }
}
