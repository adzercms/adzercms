<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261119034500 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('organization');
        $editor = $listed->edit();
        $editor->addColumn(Column::editor()->setUnquotedName('okved')->setTypeName(Types::STRING)->setLength(8)->setNotNull(false)->create());

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $editor->create())) as $sql) {
            $this->addSql($sql);
        }
    }
}
