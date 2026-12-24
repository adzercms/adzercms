<?php

declare(strict_types=1);

namespace AdzerCMS\Shop\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224233000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $priced = $this->sm->introspectTableByUnquotedName('shop_variant');
        $discounted = $priced->edit()
            ->addColumn(Column::editor()->setUnquotedName('discounted')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(2)->setNotNull(false)->create())
            ->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($priced, $discounted)) as $sql) {
            $this->addSql($sql);
        }
    }
}
