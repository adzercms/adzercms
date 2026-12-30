<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230130000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $places = $this->sm->introspectTableByUnquotedName('text_place');
        $paged = $places->edit()
            ->addColumn(Column::editor()->setUnquotedName('page')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($places, $paged)) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql("DELETE FROM text_place WHERE kind = 'part'");
        $this->addSql("UPDATE text_place SET page = place WHERE kind = 'page'");
    }
}
