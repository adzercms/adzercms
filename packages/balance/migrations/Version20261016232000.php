<?php

declare(strict_types=1);

namespace AdzerCMS\Balance\Migrations;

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

final class Version20261016232000 extends AbstractMigration
{
    private const BATCH = 500;

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $account = Table::editor()
            ->setUnquotedName('balance_account')
            ->setColumns(
                Column::editor()->setUnquotedName('number')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('balance')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('last_payment_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('user_id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_49dd741e96901f54')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('number')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_49dd741ea76ed395')
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        $entry = Table::editor()
            ->setUnquotedName('ledger_entry')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('occurred_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('amount')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('kind')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('description')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('manual')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('payment_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_64272a694c3a3bb')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('payment_id')->create(),
                Index::editor()->setUnquotedName('idx_ledger_user_time')->setUnquotedColumnNames('user_id', 'occurred_at')->create(),
                Index::editor()->setUnquotedName('idx_ledger_time')->setUnquotedColumnNames('occurred_at')->create(),
                Index::editor()->setUnquotedName('idx_64272a69a76ed395')->setUnquotedColumnNames('user_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_64272a69a76ed395')
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->create(),
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_64272a694c3a3bb')
                    ->setUnquotedReferencingColumnNames('payment_id')
                    ->setUnquotedReferencedTableName('payment')
                    ->setUnquotedReferencedColumnNames('id')
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL($this->sm->tablesExist(['ledger_entry']) ? [$account] : [$account, $entry]) as $sql) {
            $this->addSql($sql);
        }

        $ordinal = 0;
        foreach (array_chunk($this->connection->fetchFirstColumn('SELECT id FROM users ORDER BY id'), self::BATCH) as $users) {
            $values = [];
            foreach ($users as $user) {
                array_push($values, $user, \sprintf('u%06d', ++$ordinal));
            }
            $this->addSql('INSERT INTO balance_account (user_id, number, balance) VALUES '.implode(', ', array_fill(0, \count($users), '(?, ?, 0)')), $values);
        }
    }
}
