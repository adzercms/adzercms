<?php

declare(strict_types=1);

namespace AdzerCMS\Opotopo\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224151000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $delivery = Table::editor()
            ->setUnquotedName('opotopo_delivery')
            ->setColumns(
                Column::editor()->setUnquotedName('webhook_id')->setTypeName(Types::STRING)->setLength(190)->create(),
                Column::editor()->setUnquotedName('processed_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('webhook_id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_opotopo_delivery_processed_at')->setUnquotedColumnNames('processed_at')->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$delivery]) as $sql) {
            $this->addSql($sql);
        }
    }
}
