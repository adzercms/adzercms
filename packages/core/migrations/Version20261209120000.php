<?php

declare(strict_types=1);

namespace AdzerCMS\Core\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $places = Table::editor()
            ->setUnquotedName('text_place')
            ->setColumns(
                Column::editor()->setUnquotedName('domain')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('message')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('kind')->setTypeName(Types::STRING)->setLength(8)->create(),
                Column::editor()->setUnquotedName('place')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('url')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('site')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('seen_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('domain', 'message', 'kind', 'place')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_text_place_place')->setUnquotedColumnNames('kind', 'place')->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($places) as $sql) {
            $this->addSql($sql);
        }
    }
}
