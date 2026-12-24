<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226090000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $tickets = Table::editor()
            ->setUnquotedName('shop_order_ticket')
            ->setColumns(
                Column::editor()->setUnquotedName('ticket_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('order_id')->setTypeName(Types::INTEGER)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('ticket_id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_shop_order_ticket_order')->setUnquotedColumnNames('order_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_shop_order_ticket_order')
                    ->setUnquotedReferencingColumnNames('order_id')
                    ->setUnquotedReferencedTableName('shop_order')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($tickets) as $sql) {
            $this->addSql($sql);
        }
    }
}
