<?php

declare(strict_types=1);

namespace AdzerCMS\Pages\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226051500 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $this->zone('pages', 'path', 'uniq_pages_path', 'idx_pages_position');
        $this->zone('page_paths', 'path', 'uniq_page_paths_path');
        $this->zone('page_menu', 'section', 'uniq_page_menu_section');
        $this->zone('page_heads', 'page', 'uniq_page_heads_page');
    }

    /**
     * @param non-empty-string      $name
     * @param non-empty-string      $key
     * @param non-empty-string      $unique
     * @param non-empty-string|null $order
     */
    private function zone(string $name, string $key, string $unique, ?string $order = null): void
    {
        $table = $this->sm->introspectTableByUnquotedName($name);
        $zoned = $table->edit()
            ->addColumn(Column::editor()->setUnquotedName('zone')->setTypeName(Types::STRING)->setLength(16)->setDefaultValue('')->create())
            ->dropIndexByUnquotedName($unique)
            ->addIndex(Index::editor()->setUnquotedName($unique)->setType(IndexType::UNIQUE)->setUnquotedColumnNames('zone', $key)->create());
        if (null !== $order) {
            $zoned
                ->dropIndexByUnquotedName($order)
                ->addIndex(Index::editor()->setUnquotedName($order)->setUnquotedColumnNames('zone', 'position')->create());
        }

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($table, $zoned->create())) as $sql) {
            $this->addSql($sql);
        }
    }
}
