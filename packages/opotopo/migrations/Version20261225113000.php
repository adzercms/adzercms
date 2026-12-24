<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225113000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $fulfillment = Table::editor()
            ->setUnquotedName('opotopo_fulfillment')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::GUID)->create(),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('method')->setTypeName(Types::STRING)->setLength(32)->create(),
                Column::editor()->setUnquotedName('actions')->setTypeName(Types::JSON)->create(),
                Column::editor()->setUnquotedName('shipment_id')->setTypeName(Types::GUID)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('carrier_name')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('tracking_number')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('due_at')->setTypeName(Types::DATETIME_IMMUTABLE)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$fulfillment]) as $sql) {
            $this->addSql($sql);
        }
    }
}
