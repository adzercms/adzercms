<?php

declare(strict_types=1);

namespace AdzerCMS\Mobile\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205120000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $tokens = Table::editor()
            ->setUnquotedName('mobile_token')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('receipt')->setTypeName(Types::STRING)->setLength(190)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('sent')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('token')->setTypeName(Types::STRING)->setLength(190)->create(),
                Column::editor()->setUnquotedName('seen')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_mobile_token')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('token')->create(),
                Index::editor()->setUnquotedName('idx_mobile_token_sent')->setUnquotedColumnNames('sent')->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$tokens]) as $sql) {
            $this->addSql($sql);
        }
    }
}
