<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261028143000 extends AbstractMigration
{
    private const CONTACTS = ['phone' => 15, 'email' => 255, 'site' => 255];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('organization');
        $editor = $listed->edit();
        foreach (self::CONTACTS as $name => $length) {
            $editor->addColumn(Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create());
        }

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $editor->create())) as $sql) {
            $this->addSql($sql);
        }
    }
}
