<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225070000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $settings = $this->sm->introspectTableByUnquotedName('setting');
        $this->alter($settings, $settings->edit()
            ->modifyColumnByUnquotedName('name', static function (ColumnEditor $editor): void {
                $editor->setLength(81);
            })
            ->create());

        $notices = $this->sm->introspectTableByUnquotedName('notice');
        $this->alter($notices, $notices->edit()
            ->addColumn(Column::editor()->setUnquotedName('zone')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create())
            ->create());
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
