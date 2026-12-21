<?php

declare(strict_types=1);

namespace AdzerCMS\Organizations\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261017100000 extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $organization = $this->sm->introspectTableByUnquotedName('organization');
        $owned = $organization->edit()->dropIndexByUnquotedName('idx_organization_owner')->create();

        foreach ($this->platform->getAlterTableSQL($this->sm->createComparator()->compareTables($organization, $owned)) as $sql) {
            $this->addSql($sql);
        }
    }
}
