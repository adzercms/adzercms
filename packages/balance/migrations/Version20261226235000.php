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

final class Version20261226235000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $balance = Table::editor()
            ->setUnquotedName('account_balance')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('amount')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('last_payment_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('currency')->setTypeName(Types::STRING)->setLength(3)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_65df0bb6a76ed395')->setUnquotedColumnNames('user_id')->create(),
                Index::editor()->setUnquotedName('uniq_account_balance_currency')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('user_id', 'currency')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_65df0bb6a76ed395')
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName('balance_account')
                    ->setUnquotedReferencedColumnNames('user_id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();
        foreach ($this->platform->getCreateTablesSQL([$balance]) as $sql) {
            $this->addSql($sql);
        }
        $this->addSql("INSERT INTO account_balance (user_id, currency, amount, last_payment_at) SELECT user_id, 'RUB', balance, last_payment_at FROM balance_account WHERE balance <> 0 OR last_payment_at IS NOT NULL");

        $account = $this->sm->introspectTableByUnquotedName('balance_account');
        $this->alter($account, $account->edit()->dropColumnByUnquotedName('balance')->dropColumnByUnquotedName('last_payment_at')->create());

        $entry = $this->sm->introspectTableByUnquotedName('ledger_entry');
        $this->alter($entry, $entry->edit()
            ->addColumn(Column::editor()->setUnquotedName('currency')->setTypeName(Types::STRING)->setLength(3)->setDefaultValue('RUB')->create())
            ->create());
    }

    private function alter(Table $from, Table $to): void
    {
        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($from, $to)) as $sql) {
            $this->addSql($sql);
        }
    }
}
