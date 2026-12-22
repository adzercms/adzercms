<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223020000 extends AbstractMigration
{
    private const FLAGS = ['header_hidden', 'footer_hidden', 'unindexed'];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $pages = $this->sm->introspectTableByUnquotedName('pages');
        $open = $pages->edit()->addColumn(Column::editor()->setUnquotedName('card')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create());
        foreach (self::FLAGS as $flag) {
            $open->addColumn(Column::editor()->setUnquotedName($flag)->setTypeName(Types::BOOLEAN)->setNotNull(false)->create());
        }
        $open = $open->create();
        $closed = $open->edit();
        foreach (self::FLAGS as $flag) {
            $closed->modifyColumnByUnquotedName($flag, static function (ColumnEditor $editor): void {
                $editor->setNotNull(true);
            });
        }
        $closed = $closed->create();

        $this->alter($pages, $open);
        $this->addSql('UPDATE pages SET '.implode(', ', array_map(static fn (string $flag): string => $flag.' = FALSE', self::FLAGS)));
        $this->alter($open, $closed);
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
