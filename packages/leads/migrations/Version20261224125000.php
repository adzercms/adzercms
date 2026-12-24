<?php

declare(strict_types=1);

namespace AdzerCMS\Leads\Migrations;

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

final class Version20261224125000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $leads = $this->sm->introspectTableByUnquotedName('leads');
        $billed = $leads->edit()
            ->addColumn(Column::editor()->setUnquotedName('bill')->setTypeName(Types::STRING)->setLength(16)->setNotNull(false)->create())
            ->addColumn(Column::editor()->setUnquotedName('pay_key')->setTypeName(Types::STRING)->setLength(32)->setNotNull(false)->create())
            ->addIndex(Index::editor()->setUnquotedName('uniq_leads_pay_key')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('pay_key')->create())
            ->create();
        $payment = Table::editor()
            ->setUnquotedName('lead_payment')
            ->setColumns(
                Column::editor()->setUnquotedName('payment_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('lead_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('payment_id')->create())
            ->setIndexes(Index::editor()->setUnquotedName('idx_lead_payment_lead')->setUnquotedColumnNames('lead_id')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_lead_payment_lead')
                    ->setUnquotedReferencingColumnNames('lead_id')
                    ->setUnquotedReferencedTableName('leads')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ([...$this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($leads, $billed)), ...$this->platform->getCreateTableSQL($payment)] as $sql) {
            $this->addSql($sql);
        }
    }
}
