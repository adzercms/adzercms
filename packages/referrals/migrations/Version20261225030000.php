<?php

declare(strict_types=1);

namespace AdzerCMS\Referrals\Migrations;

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

final class Version20261225030000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $invite = Table::editor()
            ->setUnquotedName('referrals_invite')
            ->setColumns(
                Column::editor()->setUnquotedName('user_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('inviter_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('code')->setTypeName(Types::STRING)->setLength(32)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('user_id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('uniq_referrals_invite_code')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code')->create(),
                Index::editor()->setUnquotedName('idx_referrals_invite_inviter')->setUnquotedColumnNames('inviter_id')->create(),
            )
            ->setForeignKeyConstraints(
                self::reference('fk_referrals_invite_user', 'user_id', ReferentialAction::CASCADE),
                self::reference('fk_referrals_invite_inviter', 'inviter_id', ReferentialAction::SET_NULL),
            )
            ->create();

        foreach ($this->platform->getCreateTableSQL($invite) as $sql) {
            $this->addSql($sql);
        }
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $column
     */
    private static function reference(string $name, string $column, ReferentialAction $removal): ForeignKeyConstraint
    {
        return ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames($column)
            ->setUnquotedReferencedTableName('users')
            ->setUnquotedReferencedColumnNames('id')
            ->setOnDeleteAction($removal)
            ->create();
    }
}
