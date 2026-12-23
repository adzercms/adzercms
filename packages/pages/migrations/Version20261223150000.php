<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223150000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $menu = $this->sm->introspectTableByUnquotedName('page_menu');
        $wide = $menu->edit()
            ->modifyColumnByUnquotedName('section', static function (ColumnEditor $editor): void {
                $editor->setLength(512);
            })
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($menu, $wide)) as $sql) {
            $this->addSql($sql);
        }
    }
}
