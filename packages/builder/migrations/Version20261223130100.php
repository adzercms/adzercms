<?php

declare(strict_types=1);

namespace AdzerCMS\Builder\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223130100 extends AbstractMigration
{
    private const TABLES = ['builder_project_blocks', 'builder_saved_blocks'];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $blocks = $this->sm->introspectTableByUnquotedName($table);
            $open = $blocks->edit()
                ->addColumn(Column::editor()->setUnquotedName('anchor')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create())
                ->addColumn(Column::editor()->setUnquotedName('windowed')->setTypeName(Types::BOOLEAN)->setNotNull(false)->create())
                ->create();
            $closed = $open->edit()
                ->modifyColumnByUnquotedName('windowed', static function (ColumnEditor $editor): void {
                    $editor->setNotNull(true);
                })
                ->create();

            $this->alter($blocks, $open);
            $this->addSql('UPDATE '.$table.' SET windowed = FALSE');
            $this->alter($open, $closed);
        }
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
