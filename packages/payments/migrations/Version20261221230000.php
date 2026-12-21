<?php

declare(strict_types=1);

namespace AdzerCMS\Payments\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221230000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $closing = Table::editor()
            ->setUnquotedName('payment_closing')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('sent_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('returned_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('series')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('number')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('items')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('amount')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('phone')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('email')->setTypeName(Types::STRING)->setLength(254)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payment_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_payment_closing')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('payment_id', 'series', 'number')->create(),
                Index::editor()->setUnquotedName('idx_payment_closing_series')->setUnquotedColumnNames('series', 'number')->create(),
                Index::editor()->setUnquotedName('idx_payment_closing_sent')->setUnquotedColumnNames('sent_at')->create(),
                Index::editor()->setUnquotedName('idx_4c0be55e4c3a3bb')->setUnquotedColumnNames('payment_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_4c0be55e4c3a3bb')
                    ->setUnquotedReferencingColumnNames('payment_id')
                    ->setUnquotedReferencedTableName('payment')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$closing]) as $sql) {
            $this->addSql($sql);
        }
    }
}
