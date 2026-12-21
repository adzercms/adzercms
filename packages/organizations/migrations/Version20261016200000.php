<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Migrations;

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

final class Version20261016200000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $organization = Table::editor()
            ->setUnquotedName('organization')
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('active')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('signature')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('stamp')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('inn')->setTypeName(Types::STRING)->setLength(12)->create(),
                Column::editor()->setUnquotedName('kpp')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('ogrn')->setTypeName(Types::STRING)->setLength(15)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('address')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('director')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('director_post')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('accountant')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('bank_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('bank_bik')->setTypeName(Types::STRING)->setLength(9)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('bank_account')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('bank_correspondent')->setTypeName(Types::STRING)->setLength(20)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_organization_owner')->setUnquotedColumnNames('user_id', 'active')->create(),
                Index::editor()->setUnquotedName('idx_c1ee637ca76ed395')->setUnquotedColumnNames('user_id')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_c1ee637ca76ed395')
                    ->setUnquotedReferencingColumnNames('user_id')
                    ->setUnquotedReferencedTableName('users')
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        foreach ($this->platform->getCreateTablesSQL([$organization]) as $sql) {
            $this->addSql($sql);
        }
    }
}
