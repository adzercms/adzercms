<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\ColumnEditor;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201175104 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $connected = $this->sm->introspectTableByUnquotedName('connected_service');
        $widened = $connected->edit()
            ->modifyColumnByUnquotedName('profile', static function (ColumnEditor $editor): void {
                $editor->setLength(255);
            })
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($connected, $widened)) as $sql) {
            $this->addSql($sql);
        }
    }
}
