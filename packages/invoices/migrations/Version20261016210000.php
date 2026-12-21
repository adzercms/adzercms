<?php

declare(strict_types=1);

namespace AdzerCMS\Invoices\Migrations;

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

final class Version20261016210000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $inflow = Table::editor()
            ->setUnquotedName('inflow')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('uid')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('account')->setTypeName(Types::STRING)->setLength(20)->create(),
                Column::editor()->setUnquotedName('day')->setTypeName(Types::DATE_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('amount')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('payer_inn')->setTypeName(Types::STRING)->setLength(12)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('purpose')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('state')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('invoice_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_cbbf3f71539b0606')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('uid')->create(),
                Index::editor()->setUnquotedName('idx_inflow_day')->setUnquotedColumnNames('day')->create(),
                Index::editor()->setUnquotedName('idx_inflow_state')->setUnquotedColumnNames('state', 'day')->create(),
                Index::editor()->setUnquotedName('idx_cbbf3f712989f1fd')->setUnquotedColumnNames('invoice_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cbbf3f712989f1fd')
                    ->setUnquotedReferencingColumnNames('invoice_id')
                    ->setUnquotedReferencedTableName('invoice')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->create();

        $invoice = Table::editor()
            ->setUnquotedName('invoice')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('number')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('amount')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->create(),
                Column::editor()->setUnquotedName('vat_percent')->setTypeName(Types::SMALLINT)->create(),
                Column::editor()->setUnquotedName('purpose')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('issued_at')->setTypeName(Types::DATE_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('due_at')->setTypeName(Types::DATE_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('paid_at')->setTypeName(Types::DATE_IMMUTABLE)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('act_number')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('payer_name')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('payer_inn')->setTypeName(Types::STRING)->setLength(12)->create(),
                Column::editor()->setUnquotedName('payer_kpp')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_ogrn')->setTypeName(Types::STRING)->setLength(15)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_address')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_director')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_director_post')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_accountant')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_bank_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_bank_bik')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_bank_account')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('payer_bank_correspondent')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_name')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('seller_inn')->setTypeName(Types::STRING)->setLength(12)->create(),
                Column::editor()->setUnquotedName('seller_kpp')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_ogrn')->setTypeName(Types::STRING)->setLength(15)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_address')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_director')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_director_post')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_accountant')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_bank_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_bank_bik')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_bank_account')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_bank_correspondent')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('payer_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('seller_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_9065174496901f54')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('number')->create(),
                Index::editor()->setUnquotedName('uniq_906517446294029a')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('act_number')->create(),
                Index::editor()->setUnquotedName('idx_invoice_status')->setUnquotedColumnNames('status', 'issued_at')->create(),
                Index::editor()->setUnquotedName('idx_invoice_user')->setUnquotedColumnNames('user_id', 'issued_at')->create(),
                Index::editor()->setUnquotedName('idx_90651744a76ed395')->setUnquotedColumnNames('user_id')->create(),
                Index::editor()->setUnquotedName('idx_90651744c17ad9a9')->setUnquotedColumnNames('payer_id')->create(),
                Index::editor()->setUnquotedName('idx_906517448de820d9')->setUnquotedColumnNames('seller_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_90651744a76ed395')
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_90651744c17ad9a9')
                    ->setUnquotedReferencingColumnNames('payer_id')
                    ->setUnquotedReferencedTableName('organization')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_906517448de820d9')
                    ->setUnquotedReferencingColumnNames('seller_id')
                    ->setUnquotedReferencedTableName('organization')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::SET_NULL)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$inflow, $invoice]) as $sql) {
            $this->addSql($sql);
        }
    }
}
