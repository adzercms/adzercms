<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223190000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $operations = $this->sm->introspectTableByUnquotedName('module_operation');
        $built = $operations->edit()
            ->addColumn(Column::editor()->setUnquotedName('build')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($operations, $built)) as $sql) {
            $this->addSql($sql);
        }
        $build = (string) ($_SERVER['APP_BUILD'] ?? '');
        if ('' !== $build) {
            $this->addSql("UPDATE module_operation SET build = ? WHERE state = 'running'", [$build]);
        }
    }
}
