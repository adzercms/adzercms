<?php

declare(strict_types=1);

namespace AdzerCMS\Posts\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224151700 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $publication = Table::editor()
            ->setUnquotedName('posts_publication')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('title')->setTypeName(Types::STRING)->setLength(190)->create(),
                Column::editor()->setUnquotedName('state')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('attempts')->setTypeName(Types::SMALLINT)->create(),
                Column::editor()->setUnquotedName('address')->setTypeName(Types::STRING)->setLength(2048)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('reason')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('due_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('source')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('record')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('channel')->setTypeName(Types::STRING)->setLength(32)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_posts_publication_record')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('source', 'record', 'channel')->create(),
                Index::editor()->setUnquotedName('idx_posts_publication_state')->setUnquotedColumnNames('state', 'due_at')->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($publication) as $sql) {
            $this->addSql($sql);
        }
    }
}
