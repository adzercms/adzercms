<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261119034600 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $listed = $this->sm->introspectTableByUnquotedName('invoice');
        $editor = $listed->edit();
        foreach (['payer_okved', 'seller_okved'] as $name) {
            $editor->addColumn(Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(8)->setNotNull(false)->create());
        }

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($listed, $editor->create())) as $sql) {
            $this->addSql($sql);
        }
    }
}
