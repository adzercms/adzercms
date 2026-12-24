<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225050000 extends AbstractMigration
{
    private const COLUMNS = [
        'consent' => ['text' => Types::TEXT, 'withdrawn_at' => Types::DATETIME_IMMUTABLE],
        'notice' => ['unsubscribe' => Types::TEXT],
    ];

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            $table = $this->sm->introspectTableByUnquotedName($name);
            $editor = $table->edit();
            foreach ($columns as $column => $type) {
                $editor->addColumn(Column::editor()->setUnquotedName($column)->setTypeName($type)->setNotNull(false)->create());
            }

            foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($table, $editor->create())) as $sql) {
                $this->addSql($sql);
            }
        }
    }
}
